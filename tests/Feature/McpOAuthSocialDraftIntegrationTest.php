<?php

namespace Tests\Feature;

use App\Models\McpOAuthUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

final class McpOAuthSocialDraftIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $callback = 'https://chatgpt.com/connector_platform_oauth_redirect';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config()->set('mcp.gateway_enabled', true);
        // Tests may simulate the full staging acceptance gate. Production
        // config/mcp.php intentionally ships oauth_ready=false.
        config()->set('mcp.oauth_provider_staging_enabled', true);
        config()->set('mcp.oauth_ready', true);
        config()->set('mcp.oauth_provider_accepted', true);
        config()->set('mcp.oauth_resource', 'https://learncambodia.com/api/mcp/oauth');
        config()->set('mcp.oauth_redirect_uri', $this->callback);
        config()->set('mcp.remote_writes_enabled', false);
    }


    /**
     * Only enabled-flow tests need signing keys. Keep the disabled-gate
     * tests independent of this fixture, and never write to storage or .env.
     */
    private function configureEphemeralPassportKeys(): void
    {
        $this->assertTrue($this->app->environment('testing'));
        $key = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        $this->assertNotFalse($key);
        $this->assertTrue(openssl_pkey_export($key, $privateKey));
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);
        config()->set('passport.private_key', $privateKey);
        config()->set('passport.public_key', $details['key']);
    }

    private function setupClient(): string
    {
        $owner = User::factory()->create(['role'=>User::ROLE_ADMIN, 'email_verified_at'=>now()]);
        $oauthOwner = McpOAuthUser::query()->findOrFail($owner->id);
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            name: 'ChatGPT MCP Test',
            redirectUris: [$this->callback],
            confidential: false,
            user: $oauthOwner,
        );
        config()->set('mcp.oauth_client_id', (string) $client->getKey());
        return (string) $client->getKey();
    }

    private function oauthQuery(string $client, array $overrides=[]): string
    {
        return http_build_query(array_merge([
            'client_id' => $client,
            'redirect_uri' => $this->callback,
            'response_type' => 'code',
            'scope' => 'mcp:read',
            'state' => str_repeat('a', 32),
            'code_challenge_method' => 'S256',
            'code_challenge' => str_repeat('b', 43),
            'resource' => 'https://learncambodia.com/api/mcp/oauth',
        ], $overrides));
    }

    public function test_signed_draft_grant_preserves_47_definitions_and_native_draft_lifecycle(): void
    {
        $this->configureEphemeralPassportKeys();
        $client = $this->setupClient();
        $policy = \App\Support\McpOAuthDraftScopePolicy::class;
        $draft = \App\Support\McpOAuthSocialDraftAuthorization::class;
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $admin->forceFill(['two_factor_secret' => encrypt('TEST-ONLY-BASE32-SECRET'), 'two_factor_confirmed_at' => now()])->save();
        $readScopes = ['mcp:read', 'mcp:social-read'];
        $scopes = [...$readScopes, $draft::SCOPE];
        $this->assertFalse($draft::enabled());
        $this->assertFalse($policy::permitsIssuedScopes($scopes, $admin));
        $issue = function (array $requested) use ($admin, $client): array {
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization' => '']);
            $this->actingAs($admin, 'web')->withSession(['auth.password_confirmed_at' => time()]);
            $verifier = str_repeat('E', 48);
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            $state = bin2hex(random_bytes(16));
            $consent = $this->get('/mcp/oauth/authorize?'.$this->oauthQuery($client, [
                'scope' => implode(' ', $requested), 'state' => $state, 'code_challenge' => $challenge,
            ]))->assertOk();
            preg_match('/name="auth_token" value="([^"]+)"/', $consent->getContent(), $matches);
            preg_match('/name="_token" value="([^"]+)"/', $consent->getContent(), $csrf);
            $approved = $this->post('/mcp/oauth/authorize', ['state' => $state, 'client_id' => $client,
                'auth_token' => $matches[1], '_token' => $csrf[1]])->assertRedirect();
            parse_str(parse_url($approved->headers->get('Location'), PHP_URL_QUERY) ?? '', $parameters);
            $this->assertSame($state, $parameters['state'] ?? null);
            return $this->postJson('/api/mcp/oauth/token', [
                'grant_type' => 'authorization_code', 'client_id' => $client, 'code' => $parameters['code'],
                'redirect_uri' => $this->callback, 'code_verifier' => $verifier, 'resource' => config('mcp.oauth_resource'),
            ])->assertOk()->json();
        };
        $rpc = function (string $token, string $method, array $params = []) {
            $this->app['auth']->forgetGuards();
            return $this->withToken($token)->postJson('/api/mcp/oauth', [
                'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params,
            ]);
        };
        // All existing educational scope gates are enabled only in this
        // disposable test, to compare the complete 44-tool legacy registry.
        config()->set([
            'mcp.oauth_draft_writes_accepted' => true,
            'mcp.oauth_draft_writes_enabled' => true,
            'mcp.oauth_draft_scope_issuance_enabled' => true,
            'mcp.oauth_native_course_builder_rehearsal' => true,
            'mcp.oauth_draft_media_rehearsal' => true,
            'mcp.oauth_curriculum_edit_rehearsal' => true,
            'mcp.oauth_assessment_rehearsal' => true,
            'mcp.oauth_assessment_media_rehearsal' => true,
            'mcp.oauth_assessment_advanced_rehearsal' => true,
            'mcp.oauth_assessment_audio_rehearsal' => true,
            'mcp.oauth_assessment_guest_rehearsal' => true,
            'guest-assessment.rehearsal' => true,
            'filesystems.managed' => 'local',
            'filesystems.disks.local.driver' => 'local',
        ]);
        Passport::tokensCan($policy::scopes());
        config()->set('mcp.oauth_social_read_rehearsal', true);
        Passport::tokensCan($policy::scopes());
        $read = $issue($readScopes)['access_token'];
        $before = $rpc($read, 'tools/list')->assertOk()->json('result.tools');
        $this->assertCount(47, $before);
        $this->assertArrayNotHasKey($draft::SCOPE, $policy::scopes());
        $rpc($read, 'tools/call', ['name' => 'create_social_post_draft', 'arguments' => []])
            ->assertJsonPath('result.isError', true);
        config()->set('mcp.oauth_social_draft_rehearsal', true);
        Passport::tokensCan($policy::scopes());
        $this->assertTrue($policy::permitsIssuedScopes($scopes, $admin));
        foreach ([['mcp:read', $draft::SCOPE], [...$scopes, 'mcp:write'], [...$scopes, '*'], [...$scopes, $draft::SCOPE]] as $bad) {
            $this->assertFalse($policy::permitsIssuedScopes($bad, $admin));
            $this->assertFalse($policy::permitsAuthorization(implode(' ', $bad), $admin));
        }
        $after = $rpc($read, 'tools/list')->assertOk()->json('result.tools');
        $this->assertCount(50, $after);
        $this->assertSame($before, array_slice($after, 0, 47));
        $this->assertSame(['get_social_post_draft', 'create_social_post_draft', 'update_social_post_draft'], array_column(array_slice($after, 47), 'name'));
        foreach (array_slice($after, 47) as $definition) {
            $this->assertSame([['type' => 'oauth2', 'scopes' => $scopes]], $definition['securitySchemes']);
        }
        $rpc($read, 'tools/call', ['name' => 'create_social_post_draft', 'arguments' => []])->assertForbidden();
        $this->travel(61)->seconds();
        $legacy = $issue(['mcp:read', 'mcp:write'])['access_token'];
        $this->assertSame($after, $rpc($legacy, 'tools/list')->assertOk()->json('result.tools'));
        $rpc($legacy, 'tools/call', ['name' => 'create_social_post_draft', 'arguments' => []])->assertForbidden();
        $this->travel(61)->seconds();
        $token = $issue($scopes)['access_token'];
        $this->assertSame($after, $rpc($token, 'tools/list')->assertOk()->json('result.tools'));

        $page = \App\Models\SocialPublishingPage::create(['provider' => 'facebook', 'page_id' => '12345',
            'name' => 'QA Page', 'access_token' => 'fixture-secret', 'verified_at' => now(), 'connected_by' => $admin->id]);
        $other = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $foreign = \App\Models\SocialPublishingPage::create(['provider' => 'linkedin-member', 'page_id' => 'foreign-member',
            'name' => 'Foreign', 'access_token' => 'foreign-secret', 'verified_at' => now(),
            'token_expires_at' => now()->addDay(), 'connected_by' => $other->id]);
        $otherPost = \App\Models\SocialPublishingPost::create(['public_id' => (string) \Illuminate\Support\Str::ulid(),
            'social_publishing_page_id' => $page->id, 'created_by' => $other->id, 'body' => 'Other draft', 'status' => 'draft']);
        $call = fn (string $name, array $args) => $rpc($token, 'tools/call', ['name' => $name, 'arguments' => $args]);
        $create = ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'destination_id' => $page->id, 'body' => 'Original text'];
        $created = $call('create_social_post_draft', $create)->assertOk()->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $this->assertSame('draft', $created['status']);
        $this->assertSame('created', $created['operation_status']);
        $this->assertSame($create['request_id'], $created['receipt_id']);
        $this->assertDatabaseHas('mcp_action_audits', ['id' => $create['request_id'], 'tool' => 'create_social_post_draft', 'http_status' => 200]);
        $call('create_social_post_draft', $create)->assertJsonPath('result.structuredContent.replayed', true)
            ->assertJsonPath('result.structuredContent.post_id', $created['post_id']);
        $this->assertDatabaseCount('social_publishing_posts', 2);
        $call('create_social_post_draft', array_replace($create, ['body' => 'Changed retry']))
            ->assertJsonPath('result.structuredContent.http_status', 409);
        $call('create_social_post_draft', array_replace($create, ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'destination_id' => $foreign->id]))
            ->assertJsonPath('result.structuredContent.http_status', 404);
        $call('create_social_post_draft', $create + ['scheduled_at' => now()->addDay()->toISOString()])
            ->assertJsonPath('result.structuredContent.http_status', 422);

        $call('get_social_post_draft', ['post_id' => $otherPost->public_id])->assertJsonPath('result.structuredContent.http_status', 404);
        $readDraft = $call('get_social_post_draft', ['post_id' => $created['post_id']])->assertOk()
            ->assertJsonPath('result.structuredContent.body', 'Original text')->json('result.structuredContent');
        $this->assertDatabaseHas('mcp_action_audits', ['id' => $readDraft['receipt_id'], 'operation' => 'READ']);
        $native = \App\Models\SocialPublishingPost::where('public_id', $created['post_id'])->firstOrFail();
        $native->update(['photos' => [['path' => 'private/fixture.jpg', 'mime' => 'image/jpeg']]]);
        // MySQL normalizes JSON object key order on storage. Compare the actual
        // persisted snapshot before and after the body-only update, not the
        // unsynchronized in-memory fixture serialization.
        $native->refresh();
        $persistedPhotos = $native->photos;
        $persistedRawPhotos = $native->getRawOriginal('photos');
        $update = ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'post_id' => $created['post_id'],
            'expected_revision' => $readDraft['revision'], 'body' => 'Updated text'];
        $call('update_social_post_draft', $update)->assertJsonPath('result.structuredContent.http_status', 409);
        $fresh = $call('get_social_post_draft', ['post_id' => $created['post_id']])->assertOk()->json('result.structuredContent');
        $this->assertStringNotContainsString('private/fixture.jpg', json_encode($fresh));
        $update['expected_revision'] = $fresh['revision'];
        $changed = $call('update_social_post_draft', $update)->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $this->assertNotSame($fresh['revision'], $changed['revision']);
        $this->assertSame('Updated text', $native->fresh()->body);
        $afterUpdate = $native->fresh();
        $this->assertSame($persistedPhotos, $afterUpdate->photos);
        $this->assertSame($persistedRawPhotos, $afterUpdate->getRawOriginal('photos'));
        $call('update_social_post_draft', $update)->assertJsonPath('result.structuredContent.replayed', true);
        $native->update(['status' => 'scheduled', 'scheduled_at' => now()->addDay(), 'published_by' => $admin->id]);
        $call('update_social_post_draft', $update)->assertJsonPath('result.structuredContent.http_status', 409);
        $call('get_social_post_draft', ['post_id' => $native->public_id])->assertJsonPath('result.structuredContent.http_status', 409);
        $this->assertSame('scheduled', $native->fresh()->status);
        $this->assertNull($native->fresh()->remote_id);
        $this->assertDatabaseCount('social_publishing_posts', 2);
        $call('list_social_destinations', [])->assertJsonPath('result.isError', false);
        $call('create_draft_articles', [])->assertJsonPath('result.isError', true);
        config()->set('mcp.oauth_social_draft_rehearsal', false);
        $call('get_social_post_draft', ['post_id' => $native->public_id])->assertForbidden();
        $rpc($read, 'tools/list')->assertOk()->assertJsonCount(47, 'result.tools');
    }

    public function test_production_draft_gates_require_read_acceptance_and_same_selected_admin(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $admin->forceFill(['two_factor_secret' => encrypt('TEST-ONLY-BASE32-SECRET'), 'two_factor_confirmed_at' => now()])->save();
        $draft = \App\Support\McpOAuthSocialDraftAuthorization::class;
        config()->set([
            'mcp.oauth_client_id' => (string) \Illuminate\Support\Str::uuid(),
            'mcp.oauth_redirect_uri' => 'https://chatgpt.com/connector/oauth/testcallback123',
            'mcp.oauth_production_accepted' => true, 'mcp.oauth_production_enabled' => true,
            'mcp.oauth_discovery_enabled' => true, 'mcp.oauth_provider_staging_enabled' => false,
            'mcp.oauth_production_registration_enabled' => false,
            'mcp.oauth_social_read_production_accepted' => true,
            'mcp.oauth_social_read_production_enabled' => true,
            'mcp.oauth_social_read_production_admin_id' => (string) $admin->id,
        ]);
        $this->app->instance('env', 'production');
        try {
            $this->assertFalse($draft::enabled());
            config()->set('mcp.oauth_social_draft_production_accepted', true);
            $this->assertFalse($draft::enabled());
            config()->set('mcp.oauth_social_draft_production_enabled', true);
            $this->assertFalse($draft::enabled());
            config()->set('mcp.oauth_social_draft_production_admin_id', (string) ($admin->id + 1));
            $this->assertFalse($draft::eligible($admin));
            config()->set('mcp.oauth_social_draft_production_admin_id', (string) $admin->id);
            $this->assertTrue($draft::eligible($admin));
            config()->set('mcp.oauth_social_read_production_enabled', false);
            $this->assertFalse($draft::enabled());
            config()->set('mcp.oauth_social_read_production_enabled', true);
            config()->set('mcp.oauth_social_draft_rehearsal', true);
            $this->assertFalse($draft::enabled());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
