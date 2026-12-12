<?php

namespace Tests\Feature;

use App\Models\McpOAuthUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

final class McpOAuthSocialReadIntegrationTest extends TestCase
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

    public function test_separate_signed_social_read_scope_preserves_existing_definitions_and_audits_calls(): void
    {
        $this->configureEphemeralPassportKeys();
        $client = $this->setupClient();
        $policy = \App\Support\McpOAuthDraftScopePolicy::class;
        $social = \App\Support\McpOAuthSocialReadAuthorization::class;
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $admin->forceFill(['two_factor_secret' => encrypt('TEST-ONLY-BASE32-SECRET'), 'two_factor_confirmed_at' => now()])->save();
        $scopes = ['mcp:read', $social::SCOPE];
        $this->assertFalse($social::enabled());
        $this->assertArrayNotHasKey($social::SCOPE, $policy::scopes());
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
        $old = $issue(['mcp:read'])['access_token'];
        $before = $rpc($old, 'tools/list')->assertOk()->json('result.tools');
        $this->assertCount(44, $before);
        $rpc($old, 'tools/call', ['name' => 'list_social_destinations', 'arguments' => []])
            ->assertJsonPath('result.isError', true);
        config()->set('mcp.oauth_social_read_rehearsal', true);
        Passport::tokensCan($policy::scopes());
        $this->assertTrue($social::enabled());
        $this->assertTrue($policy::permitsIssuedScopes($scopes, $admin));
        foreach ([[$social::SCOPE], [...$scopes, 'mcp:write'], [...$scopes, $social::SCOPE], [...$scopes, '*']] as $bad) {
            $this->assertFalse($policy::permitsIssuedScopes($bad, $admin));
            $this->assertFalse($policy::permitsAuthorization(implode(' ', $bad), $admin));
        }
        $after = $rpc($old, 'tools/list')->assertOk()->json('result.tools');
        $this->assertSame($before, array_slice($after, 0, count($before)));
        $this->assertCount(47, $after);
        $this->assertSame(['list_social_destinations', 'list_social_posts', 'get_social_post_status'],
            array_column(array_slice($after, count($before)), 'name'));
        foreach (array_slice($after, count($before)) as $definition) {
            $this->assertSame([['type' => 'oauth2', 'scopes' => $scopes]], $definition['securitySchemes']);
            $this->assertTrue($definition['annotations']['readOnlyHint']);
        }
        $rpc($old, 'tools/call', ['name' => 'list_social_destinations', 'arguments' => []])
            ->assertForbidden()->assertJsonPath('result.isError', true);
        $this->travel(61)->seconds();
        $write = $issue(['mcp:read', 'mcp:write'])['access_token'];
        $this->assertSame($after, $rpc($write, 'tools/list')->assertOk()->json('result.tools'));
        $rpc($write, 'tools/call', ['name' => 'list_social_destinations', 'arguments' => []])
            ->assertForbidden()->assertJsonPath('result.isError', true);
        $this->travel(61)->seconds();
        $issued = $issue($scopes);
        $token = $issued['access_token'];
        $this->assertSame($after, $rpc($token, 'tools/list')->assertOk()->json('result.tools'));
        $page = \App\Models\SocialPublishingPage::create([
            'provider' => 'facebook', 'page_id' => '12345', 'name' => 'QA Page',
            'access_token' => 'fixture-secret', 'verified_at' => now(), 'connected_by' => $admin->id,
        ]);
        $other = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $foreign = \App\Models\SocialPublishingPage::create([
            'provider' => 'linkedin-member', 'page_id' => 'foreign-member', 'name' => 'Foreign',
            'access_token' => 'foreign-secret', 'verified_at' => now(), 'token_expires_at' => now()->addDay(), 'connected_by' => $other->id,
        ]);
        $post = \App\Models\SocialPublishingPost::create([
            'public_id' => (string) \Illuminate\Support\Str::ulid(), 'social_publishing_page_id' => $page->id,
            'created_by' => $admin->id, 'body' => 'Fixture only', 'status' => 'draft',
        ]);
        $privatePost = \App\Models\SocialPublishingPost::create([
            'public_id' => (string) \Illuminate\Support\Str::ulid(), 'social_publishing_page_id' => $foreign->id,
            'created_by' => $other->id, 'body' => 'Private fixture', 'status' => 'draft',
        ]);
        $destinations = $rpc($token, 'tools/call', ['name' => 'list_social_destinations', 'arguments' => []])
            ->assertOk()->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $this->assertSame(1, $destinations['total']);
        $this->assertSame($page->id, $destinations['items'][0]['destination_id']);
        $this->assertStringNotContainsString('fixture-secret', json_encode($destinations));
        $this->assertDatabaseHas('mcp_action_audits', ['id' => $destinations['receipt_id'], 'tool' => 'list_social_destinations', 'http_status' => 200]);
        $rpc($token, 'tools/call', ['name' => 'list_social_posts', 'arguments' => ['status' => 'draft']])
            ->assertOk()->assertJsonPath('result.structuredContent.total', 1);
        $rpc($token, 'tools/call', ['name' => 'get_social_post_status', 'arguments' => ['post_id' => $post->public_id]])
            ->assertOk()->assertJsonPath('result.structuredContent.status', 'draft')
            ->assertJsonPath('result.structuredContent.status_source', 'local_scheduler_record');
        $rpc($token, 'tools/call', ['name' => 'get_social_post_status', 'arguments' => ['post_id' => $privatePost->public_id]])
            ->assertOk()->assertJsonPath('result.structuredContent.http_status', 404);
        $rpc($token, 'tools/call', ['name' => 'list_social_destinations', 'arguments' => ['include_tokens' => true]])
            ->assertOk()->assertJsonPath('result.structuredContent.http_status', 422);
        $rpc($token, 'tools/call', ['name' => 'create_draft_articles', 'arguments' => []])
            ->assertJsonPath('result.isError', true);
        $this->assertDatabaseCount('social_publishing_posts', 2);
        $admin->forceFill(['admin_permissions' => ['learning']])->save();
        $rpc($token, 'tools/call', ['name' => 'list_social_destinations', 'arguments' => []])->assertForbidden();
        $admin->forceFill(['admin_permissions' => null])->save();
        $record = DB::table('oauth_access_tokens')->where('user_id', $admin->id)->get()
            ->first(fn ($record) => $social::exactScopes(json_decode($record->scopes, true)));
        $this->assertNotNull($record);
        $binding = DB::table('mcp_oauth_token_audiences')->where('access_token_id', $record->id);
        $original = (array) $binding->first();
        $binding->delete();
        $rpc($token, 'tools/call', ['name' => 'list_social_destinations', 'arguments' => []])->assertForbidden();
        DB::table('mcp_oauth_token_audiences')->insert($original);
        config()->set('mcp.oauth_social_read_rehearsal', false);
        $rpc($token, 'tools/call', ['name' => 'list_social_destinations', 'arguments' => []])->assertForbidden();
        $rpc($old, 'tools/list')->assertOk()->assertJsonCount(44, 'result.tools');
        config()->set('mcp.oauth_social_read_rehearsal', true);
        DB::table('oauth_access_tokens')->where('id', $record->id)->update(['revoked' => true]);
        $denied = $rpc($token, 'tools/call', ['name' => 'list_social_destinations', 'arguments' => []]);
        $this->assertContains($denied->getStatusCode(), [401, 403]);
    }

    public function test_production_requires_separate_acceptance_enablement_and_selected_admin(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $admin->forceFill(['two_factor_secret' => encrypt('TEST-ONLY-BASE32-SECRET'), 'two_factor_confirmed_at' => now()])->save();
        $social = \App\Support\McpOAuthSocialReadAuthorization::class;
        config()->set([
            'mcp.oauth_client_id' => (string) \Illuminate\Support\Str::uuid(),
            'mcp.oauth_redirect_uri' => 'https://chatgpt.com/connector/oauth/testcallback123',
            'mcp.oauth_production_accepted' => true, 'mcp.oauth_production_enabled' => true,
            'mcp.oauth_discovery_enabled' => true, 'mcp.oauth_provider_staging_enabled' => false,
            'mcp.oauth_production_registration_enabled' => false,
        ]);
        $this->app->instance('env', 'production');
        try {
            $this->assertFalse($social::enabled());
            config()->set('mcp.oauth_social_read_production_accepted', true);
            $this->assertFalse($social::enabled());
            config()->set('mcp.oauth_social_read_production_enabled', true);
            $this->assertFalse($social::enabled());
            config()->set('mcp.oauth_social_read_production_admin_id', (string) ($admin->id + 1));
            $this->assertFalse($social::eligible($admin));
            config()->set('mcp.oauth_social_read_production_admin_id', (string) $admin->id);
            $this->assertTrue($social::eligible($admin));
            config()->set('mcp.oauth_social_read_rehearsal', true);
            $this->assertFalse($social::enabled());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
