<?php

namespace Tests\Feature;

use App\Models\McpOAuthUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

final class McpOAuthSocialScheduleIntegrationTest extends TestCase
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

    public function test_signed_schedule_grant_preserves_52_definitions_and_requires_browser_batch_approval(): void
    {
        $this->configureEphemeralPassportKeys();
        $client = $this->setupClient();
        $policy = \App\Support\McpOAuthDraftScopePolicy::class;
        $schedule = \App\Support\McpOAuthSocialScheduleAuthorization::class;
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $admin->forceFill(['two_factor_secret' => encrypt('TEST-ONLY-BASE32-SECRET'), 'two_factor_confirmed_at' => now()])->save();
        $mediaScopes = ['mcp:read', 'mcp:social-read', 'mcp:social-draft', 'mcp:social-media'];
        $scopes = [...$mediaScopes, $schedule::SCOPE];
        $this->assertFalse($schedule::enabled());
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
        config()->set([
            'mcp.oauth_social_read_rehearsal' => true, 'mcp.oauth_social_draft_rehearsal' => true,
            'mcp.oauth_social_media_rehearsal' => true,
            'social-publishing.enabled' => true, 'social-publishing.scheduler_enabled' => true,
            'social-publishing.timezone' => 'Asia/Phnom_Penh',
        ]);
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Http::fake();
        Passport::tokensCan($policy::scopes());
        $mediaToken = $issue($mediaScopes)['access_token'];
        $before = $rpc($mediaToken, 'tools/list')->assertOk()->json('result.tools');
        $this->assertCount(52, $before);
        $this->assertArrayNotHasKey($schedule::SCOPE, $policy::scopes());
        $rpc($mediaToken, 'tools/call', ['name' => 'preview_social_post_schedule', 'arguments' => ['posts' => []]])
            ->assertJsonPath('result.isError', true);
        config()->set('mcp.oauth_social_schedule_rehearsal', true);
        Passport::tokensCan($policy::scopes());
        $this->assertTrue($policy::permitsIssuedScopes($scopes, $admin));
        foreach ([['mcp:read', $schedule::SCOPE], [...$scopes, 'mcp:write'], [...$scopes, '*'], [...$scopes, $schedule::SCOPE]] as $bad) {
            $this->assertFalse($policy::permitsIssuedScopes($bad, $admin));
            $this->assertFalse($policy::permitsAuthorization(implode(' ', $bad), $admin));
        }
        $after = $rpc($mediaToken, 'tools/list')->assertOk()->json('result.tools');
        $this->assertCount(54, $after);
        $this->assertSame($before, array_slice($after, 0, 52));
        $this->assertSame(['preview_social_post_schedule', 'schedule_social_posts'], array_column(array_slice($after, 52), 'name'));
        foreach (array_slice($after, 52) as $definition) {
            $this->assertSame([['type' => 'oauth2', 'scopes' => $scopes]], $definition['securitySchemes']);
        }
        $rpc($mediaToken, 'tools/call', ['name' => 'schedule_social_posts', 'arguments' => ['approval_code' => 'invalid']])->assertForbidden();
        $this->travel(61)->seconds();
        $token = $issue($scopes)['access_token'];
        $this->assertSame($after, $rpc($token, 'tools/list')->assertOk()->json('result.tools'));
        $call = fn (string $name, array $args) => $rpc($token, 'tools/call', ['name' => $name, 'arguments' => $args]);

        $page = \App\Models\SocialPublishingPage::create(['provider' => 'facebook', 'page_id' => '123',
            'name' => 'QA Page', 'access_token' => 'fixture-secret', 'verified_at' => now(), 'connected_by' => $admin->id]);
        $other = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $other->forceFill(['email_verified_at' => now(), 'two_factor_secret' => encrypt('TEST-ONLY-BASE32-SECRET'),
            'two_factor_confirmed_at' => now()])->save();
        $foreign = \App\Models\SocialPublishingPage::create(['provider' => 'linkedin-member', 'page_id' => 'foreign',
            'name' => 'Foreign', 'access_token' => 'foreign-secret', 'verified_at' => now(),
            'connected_by' => $other->id, 'token_expires_at' => now()->addDays(3)]);
        $member = \App\Models\SocialPublishingPage::create(['provider' => 'linkedin-member', 'page_id' => 'Member_A7',
            'name' => 'Own member', 'access_token' => 'member-secret', 'verified_at' => now(),
            'connected_by' => $admin->id, 'token_expires_at' => now()->addDays(3)]);
        $make = fn ($destination, $author) => \App\Models\SocialPublishingPost::create([
            'public_id' => (string) \Illuminate\Support\Str::ulid(), 'social_publishing_page_id' => $destination->id,
            'created_by' => $author->id, 'body' => 'Fixture only', 'status' => 'draft']);
        $a = $make($page, $admin);
        $b = $make($page, $admin);
        $foreignPost = $make($foreign, $admin);
        $otherPost = $make($page, $other);
        $memberPost = $make($member, $admin);
        $when = now()->addDay()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i');
        $select = fn ($p, ?string $time = null) => ['post_id' => $p->public_id,
            'expected_revision' => $p->revision(), 'scheduled_at' => $time ?? $when];
        $preview = fn (array $items) => $call('preview_social_post_schedule', ['posts' => $items]);
        $web = function (User $user, string $action, array $data = []) {
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization' => '']);
            $this->actingAs($user, 'web')->withSession(['auth.password_confirmed_at' => time()]);
            return $this->post('/dashboard/social-media/mcp-schedule-approval/'.$action, $data);
        };
        $approve = function (string $code) use ($web, $admin): string {
            $review = $web($admin, 'review', ['preview_code' => $code])->assertOk();
            $review->assertSee('Approve reviewed batch');
            $approved = $web($admin, 'approve', ['preview_code' => $code, 'confirm' => 'yes'])->assertOk();
            $approved->assertSee('Approval granted');
            return $approved->viewData('approval');
        };

        $preview([$select($a, now()->subDay()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'))])
            ->assertJsonPath('result.structuredContent.http_status', 422);
        $preview([$select($a, now()->addDays(91)->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'))])
            ->assertJsonPath('result.structuredContent.http_status', 422);
        $preview(array_fill(0, 11, $select($a)))->assertJsonPath('result.structuredContent.http_status', 422);
        $preview([$select($a), $select($a)])->assertJsonPath('result.structuredContent.http_status', 422);
        foreach ([$foreignPost, $otherPost] as $private) {
            $preview([$select($private)])->assertJsonPath('result.structuredContent.http_status', 404);
        }
        config()->set('social-publishing.scheduler_enabled', false);
        $preview([$select($a)])->assertJsonPath('result.structuredContent.http_status', 403);
        config()->set('social-publishing.scheduler_enabled', true);
        config()->set('social-publishing.linkedin_member_enabled', false);
        $preview([$select($memberPost)])->assertJsonPath('result.structuredContent.http_status', 422);
        config()->set('social-publishing.linkedin_member_enabled', true);
        $member->update(['token_expires_at' => now()->addMinutes(30)]);
        $preview([$select($memberPost)])->assertJsonPath('result.structuredContent.http_status', 422);
        $member->update(['token_expires_at' => now()->addDays(3)]);

        // A native private photo snapshot is read and integrity-checked, never uploaded.
        $upload = \Illuminate\Http\UploadedFile::fake()->image('fixture.png', 40, 40);
        $photos = app(\App\Support\SocialPostPhotos::class)->snapshot([$upload], [], $admin);
        $a->update(['photos' => $photos]);
        $a->refresh();
        $memberPost->update(['photos' => $photos]);
        $memberPost->refresh();
        config()->set('social-publishing.linkedin_member_images_enabled', false);
        $preview([$select($memberPost)])->assertJsonPath('result.structuredContent.http_status', 422);
        $invalid = $make($page, $admin);
        $invalid->update(['photos' => [['path' => 'invalid', 'mime' => 'image/png', 'size' => 1, 'sha256' => str_repeat('a', 64)]]]);
        $invalid->refresh();
        $preview([$select($invalid)])->assertJsonPath('result.structuredContent.http_status', 422);

        $p = $preview([$select($a), $select($b)])->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $this->assertSame('approval_required', $p['status']);
        $this->assertCount(2, $p['posts']);
        $this->assertSame($when.':00+07:00', $p['posts'][0]['scheduled_at']);
        $this->assertSame(1, $p['posts'][0]['photo_count']);
        $this->assertStringNotContainsString('fixture-secret', json_encode($p));
        $this->assertStringNotContainsString('editor-media/', json_encode($p));
        $this->assertDatabaseHas('mcp_action_audits', ['id' => $p['receipt_id'], 'operation' => 'READ']);
        $this->assertSame('draft', $a->fresh()->status);
        $this->assertSame('draft', $b->fresh()->status);
        $call('schedule_social_posts', ['approval_code' => $p['preview_code']])->assertJsonPath('result.structuredContent.http_status', 403);
        $web($admin, 'approve', ['preview_code' => $p['preview_code'], 'confirm' => 'yes'])->assertForbidden();
        $web($other, 'review', ['preview_code' => $p['preview_code']])->assertForbidden();
        $web($admin, 'review', ['preview_code' => $p['preview_code']])->assertOk();
        $web($admin, 'approve', ['preview_code' => $p['preview_code']])->assertForbidden();
        $approval = $approve($p['preview_code']);
        $this->assertSame('draft', $a->fresh()->status);
        $this->assertSame('draft', $b->fresh()->status);

        // Changed second draft must reject the entire previously approved batch.
        $b->update(['body' => 'Changed after approval']);
        $b->refresh();
        $call('schedule_social_posts', ['approval_code' => $approval])->assertJsonPath('result.structuredContent.http_status', 409);
        $this->assertSame('draft', $a->fresh()->status);
        $this->assertSame('draft', $b->fresh()->status);
        $this->assertDatabaseMissing('mcp_oauth_draft_receipts', ['id' => $p['preview_id']]);
        $p2 = $preview([$select($a), $select($b)])->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $approval2 = $approve($p2['preview_code']);
        $beforePhotos = $a->fresh()->getRawOriginal('photos');
        $scheduled = $call('schedule_social_posts', ['approval_code' => $approval2])->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $this->assertSame('scheduled', $scheduled['status']);
        $this->assertSame($p2['preview_id'], $scheduled['receipt_id']);
        $this->assertCount(2, $scheduled['posts']);
        $this->assertDatabaseHas('mcp_action_audits', ['id' => $scheduled['receipt_id'], 'operation' => 'UPDATE']);
        foreach ([$a, $b] as $post) {
            $post->refresh();
            $this->assertSame('scheduled', $post->status);
            $this->assertSame($when, $post->scheduled_at->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'));
            $this->assertSame($admin->id, $post->published_by);
            $this->assertNull($post->remote_id);
            $this->assertNull($post->attempted_at);
            $this->assertNull($post->published_at);
        }
        $this->assertSame($beforePhotos, $a->getRawOriginal('photos'));
        $call('schedule_social_posts', ['approval_code' => $approval2])->assertJsonPath('result.structuredContent.replayed', true);
        $preview([$select($a)])->assertJsonPath('result.structuredContent.http_status', 409);

        // A second OAuth grant cannot use an approval issued for the first.
        $single = $make($page, $admin);
        $p3 = $preview([$select($single)])->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $approval3 = $approve($p3['preview_code']);
        $this->travel(61)->seconds();
        $otherToken = $issue($scopes)['access_token'];
        $rpc($otherToken, 'tools/call', ['name' => 'schedule_social_posts', 'arguments' => ['approval_code' => $approval3]])
            ->assertJsonPath('result.structuredContent.http_status', 403);
        $this->assertSame('draft', $single->fresh()->status);
        $call('schedule_social_posts', ['approval_code' => $approval3])->assertJsonPath('result.structuredContent.status', 'scheduled');
        $this->assertSame('scheduled', $single->fresh()->status);

        $expired = $make($page, $admin);
        $p4 = $preview([$select($expired)])->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $approval4 = $approve($p4['preview_code']);
        $this->travel(16)->minutes();
        $call('schedule_social_posts', ['approval_code' => $approval4])->assertJsonPath('result.structuredContent.http_status', 409);
        $this->assertSame('draft', $expired->fresh()->status);
        $this->assertDatabaseCount('social_publishing_posts', 8);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        config()->set('mcp.oauth_social_schedule_rehearsal', false);
        $call('preview_social_post_schedule', ['posts' => [$select($expired)]])->assertForbidden();
        $rpc($mediaToken, 'tools/list')->assertOk()->assertJsonCount(52, 'result.tools');
    }
}
