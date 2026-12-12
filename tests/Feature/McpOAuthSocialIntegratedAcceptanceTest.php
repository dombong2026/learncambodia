<?php

namespace Tests\Feature;

use App\Models\McpOAuthUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

final class McpOAuthSocialIntegratedAcceptanceTest extends TestCase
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

    public function test_all_social_grants_and_native_ten_post_workflow_with_atomic_failure_and_competing_approvals(): void
    {
        $this->configureEphemeralPassportKeys();
        $client = $this->setupClient();
        $policy = \App\Support\McpOAuthDraftScopePolicy::class;
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $admin->forceFill(['two_factor_secret' => encrypt('TEST-ONLY-BASE32-SECRET'), 'two_factor_confirmed_at' => now()])->save();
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
            'social-publishing.enabled' => true, 'social-publishing.scheduler_enabled' => true,
            'social-publishing.linkedin_member_enabled' => true,
            'social-publishing.linkedin_member_video_enabled' => true,
            'social-publishing.timezone' => 'Asia/Phnom_Penh',
        ]);
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Http::fake();
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        $scopes = ['mcp:read'];
        $families = [
            ['read', 47, \App\Support\McpOAuthSocialReadTools::catalog()],
            ['draft', 50, \App\Support\McpOAuthSocialDraftTools::catalog()],
            ['media', 52, \App\Support\McpOAuthSocialMediaTools::catalog()],
            ['schedule', 54, \App\Support\McpOAuthSocialScheduleTools::catalog()],
        ];
        foreach ($families as [$family]) {
            $this->assertFalse(config('mcp.oauth_social_'.$family.'_rehearsal'));
            $this->assertFalse(config('mcp.oauth_social_'.$family.'_production_accepted'));
            $this->assertFalse(config('mcp.oauth_social_'.$family.'_production_enabled'));
            $this->assertSame('', config('mcp.oauth_social_'.$family.'_production_admin_id'));
        }
        Passport::tokensCan($policy::scopes());
        $token = $issue($scopes)['access_token'];
        $catalog = $rpc($token, 'tools/list')->assertOk()->json('result.tools');
        $this->assertCount(44, $catalog);
        $grants = [$token];
        foreach ($families as [$family, $count, $definitions]) {
            config()->set('mcp.oauth_social_'.$family.'_rehearsal', true);
            Passport::tokensCan($policy::scopes());
            $scopes[] = 'mcp:social-'.$family;
            $this->assertTrue($policy::permitsIssuedScopes($scopes, $admin));
            $discovered = $rpc($token, 'tools/list')->assertOk()->json('result.tools');
            $this->assertCount($count, $discovered);
            $this->assertSame($catalog, array_slice($discovered, 0, count($catalog)));
            $this->assertSame($definitions, array_slice($discovered, count($catalog)));
            $rpc($token, 'tools/call', ['name' => $definitions[0]['name'], 'arguments' => ['limit' => 1]])->assertForbidden();
            $this->travel(61)->seconds();
            $token = $issue($scopes)['access_token'];
            $this->assertSame($discovered, $rpc($token, 'tools/list')->assertOk()->json('result.tools'));
            $grants[] = $token;
            $catalog = $discovered;
        }
        $this->assertCount(54, array_unique(array_column($catalog, 'name')));
        $call = fn (string $name, array $args) => $rpc($token, 'tools/call', ['name' => $name, 'arguments' => $args]);
        $ok = fn (string $name, array $args) => $call($name, $args)->assertOk()->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $uuid = fn () => (string) \Illuminate\Support\Str::uuid();
        $page = function ($provider, $id, $name) use ($admin) {
            return \App\Models\SocialPublishingPage::create(['provider' => $provider, 'page_id' => $id, 'name' => $name,
                'access_token' => 'fixture-secret', 'verified_at' => now(), 'connected_by' => $admin->id, 'token_expires_at' => now()->addDays(7)]);
        };
        $fb = $page('facebook', '123', 'QA Facebook Page');
        $li = $page('linkedin', '456', 'QA LinkedIn Page');
        $member = $page('linkedin-member', 'Member_A7', 'QA LinkedIn Profile');
        $destinations = $ok('list_social_destinations', ['limit' => 10]);
        $this->assertCount(3, $destinations['items']);
        $this->assertStringNotContainsString('fixture-secret', json_encode($destinations));
        $rows = [];
        for ($i = 0; $i < 10; $i++) {
            $destination = [$fb, $li, $member][$i % 3];
            $row = $ok('create_social_post_draft', ['request_id' => $uuid(), 'destination_id' => $destination->id,
                'body' => 'Isolated SMM.6 fixture '.($i + 1)]);
            $this->assertSame('draft', $row['status']);
            $this->assertDatabaseHas('mcp_action_audits', ['id' => $row['receipt_id'], 'operation' => 'CREATE']);
            $rows[] = $row;
        }
        $this->assertDatabaseCount('social_publishing_posts', 10);
        $original = $ok('get_social_post_draft', ['post_id' => $rows[0]['post_id']]);
        $this->assertSame('Isolated SMM.6 fixture 1', $original['body']);
        $rows[0] = $ok('update_social_post_draft', ['request_id' => $uuid(), 'post_id' => $original['post_id'],
            'expected_revision' => $original['revision'], 'body' => 'Reviewed fixture <script>window.fixtureInjected=true</script>']);
        $this->assertNotSame($original['revision'], $rows[0]['revision']);

        $upload = \Illuminate\Http\UploadedFile::fake()->image('cover.png', 160, 90);
        $photoBytes = file_get_contents($upload->getRealPath());
        $disk->put('editor-media/smm6-cover.png', $photoBytes);
        $media = \App\Models\EditorMedia::create(['context' => 'library', 'uploaded_by' => $admin->id,
            'path' => 'editor-media/smm6-cover.png', 'mime' => 'image/png', 'size' => strlen($photoBytes), 'original_name' => 'cover.png']);
        \App\Models\ContentEntry::create(['type' => 'post', 'title' => 'Fixture cover', 'slug' => 'smm6-fixture-cover',
            'status' => 'published', 'published_at' => now(), 'created_by' => $admin->id,
            'body' => 'Fixture', 'featured_kind' => 'image', 'featured_media_id' => $media->id]);
        $image = $ok('list_social_featured_media', ['kind' => 'article'])['items'][0]['ref'];
        $rows[0] = $ok('attach_social_post_media', ['request_id' => $uuid(), 'post_id' => $rows[0]['post_id'],
            'expected_revision' => $rows[0]['revision'], 'media_refs' => [$image]]);
        $this->assertSame(1, $rows[0]['photo_count']);

        // Small synthetic MP4 signature fixture; tests native integrity, not playback.
        $videoBytes = hex2bin('00000018667479706d703432000000006d70343269736f6d');
        $disk->put('editor-media/smm6-fixture.mp4', $videoBytes);
        \App\Models\EditorMedia::create(['context' => 'library', 'uploaded_by' => $admin->id, 'path' => 'editor-media/smm6-fixture.mp4',
            'mime' => 'video/mp4', 'size' => strlen($videoBytes), 'original_name' => 'fixture.mp4']);
        $video = $ok('list_social_featured_media', ['kind' => 'video'])['items'][0]['ref'];
        foreach ([1, 2] as $i) {
            $rows[$i] = $ok('attach_social_post_media', ['request_id' => $uuid(), 'post_id' => $rows[$i]['post_id'],
                'expected_revision' => $rows[$i]['revision'], 'media_refs' => [$video]]);
            $this->assertTrue($rows[$i]['has_video']);
            $post = \App\Models\SocialPublishingPost::where('public_id', $rows[$i]['post_id'])->firstOrFail();
            $this->assertSame($videoBytes, app(\App\Support\SocialPostVideo::class)->bytes($post->video));
        }
        $selection = [];
        foreach ($rows as $i => $row) {
            $selection[] = ['post_id' => $row['post_id'], 'expected_revision' => $row['revision'],
                'scheduled_at' => now()->addDay()->addMinutes(10 * $i)->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i')];
        }
        config()->set('social-publishing.linkedin_member_video_enabled', false);
        $call('preview_social_post_schedule', ['posts' => $selection])->assertJsonPath('result.structuredContent.http_status', 422);
        config()->set('social-publishing.linkedin_member_video_enabled', true);
        $preview = $ok('preview_social_post_schedule', ['posts' => $selection]);
        $this->assertCount(10, $preview['posts']);
        $this->assertSame('approval_required', $preview['status']);
        $this->assertSame(10, \App\Models\SocialPublishingPost::where('status', 'draft')->count());

        $web = function (string $action, array $data = [], bool $confirmed = true) use ($admin) {
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization' => '']);
            $this->actingAs($admin, 'web')->withSession(['auth.password_confirmed_at' => $confirmed ? time() : 0]);
            return $this->post('/dashboard/social-media/mcp-schedule-approval/'.$action, $data);
        };
        $web('review', ['preview_code' => $preview['preview_code']], false)->assertRedirect();
        $review = $web('review', ['preview_code' => $preview['preview_code']])->assertOk();
        $review->assertSee('Reviewed fixture <script>window.fixtureInjected=true</script>');
        $review->assertDontSee('<script>window.fixtureInjected=true</script>', false);
        $review->assertSee('Approve reviewed batch');
        // The global SecurityHeaders middleware also imposes max-age=0.
        $this->assertTrue($review->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($review->headers->hasCacheControlDirective('private'));
        $this->assertSame('0', (string) $review->headers->getCacheControlDirective('max-age'));
        $review->assertHeader('X-Frame-Options', 'DENY');
        $approvalResponse = $web('approve', ['preview_code' => $preview['preview_code'], 'confirm' => 'yes'])->assertOk();
        $approval = $approvalResponse->viewData('approval');
        $this->assertSame(10, \App\Models\SocialPublishingPost::where('status', 'draft')->count());

        // Export only disposable fixture responses for dedicated browser layout tests.
        if (getenv('MCP_SMM6_BROWSER_FIXTURES') === '1') {
            $dir = storage_path('framework/testing/mcp-smm6-browser');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/review.html', $review->getContent());
            file_put_contents($dir.'/approved.html', $approvalResponse->getContent());
            file_put_contents($dir.'/photo.png', $photoBytes);
            file_put_contents($dir.'/video.mp4', $videoBytes);
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization' => '']);
            $this->actingAs($admin, 'web')->withSession(['auth.password_confirmed_at' => time()]);
            $start = $this->get('/dashboard/social-media/mcp-schedule-approval')->assertOk();
            file_put_contents($dir.'/start.html', $start->getContent());
        }

        // A different approval for overlapping drafts is valid before either commits.
        $competing = $ok('preview_social_post_schedule', ['posts' => [$selection[0]]]);
        $web('review', ['preview_code' => $competing['preview_code']])->assertOk();
        $competingCode = $web('approve', ['preview_code' => $competing['preview_code'], 'confirm' => 'yes'])->assertOk()->viewData('approval');

        // Force a real mutation failure on the second row, after the first UPDATE.
        // This tests rollback after a partial write, not only pre-write validation.
        $writes = 0;
        $inject = true;
        \App\Models\SocialPublishingPost::updating(function ($post) use (&$writes, &$inject) {
            if ($inject && $post->isDirty('status') && $post->status === 'scheduled' && ++$writes === 2) {
                throw new \RuntimeException('Isolated SMM.6 injected second-row failure');
            }
        });
        $before = \App\Models\SocialPublishingPost::orderBy('id')->get()->map(fn ($p) => $p->getRawOriginal())->all();
        $call('schedule_social_posts', ['approval_code' => $approval])->assertJsonPath('result.structuredContent.http_status', 500);
        $inject = false;
        $this->assertSame(2, $writes);
        $this->assertSame($before, \App\Models\SocialPublishingPost::orderBy('id')->get()->map(fn ($p) => $p->getRawOriginal())->all());
        $this->assertDatabaseMissing('mcp_oauth_draft_receipts', ['id' => $preview['preview_id']]);
        $this->assertDatabaseMissing('mcp_action_audits', ['id' => $preview['preview_id']]);

        $result = $ok('schedule_social_posts', ['approval_code' => $approval]);
        $this->assertCount(10, $result['posts']);
        $this->assertSame($preview['preview_id'], $result['receipt_id']);
        $this->assertDatabaseHas('mcp_action_audits', ['id' => $result['receipt_id'], 'operation' => 'UPDATE']);
        $this->assertSame(10, \App\Models\SocialPublishingPost::where('status', 'scheduled')->count());
        $call('schedule_social_posts', ['approval_code' => $competingCode])->assertJsonPath('result.structuredContent.http_status', 409);
        $this->assertDatabaseMissing('mcp_oauth_draft_receipts', ['id' => $competing['preview_id']]);
        $call('schedule_social_posts', ['approval_code' => $approval])->assertJsonPath('result.structuredContent.replayed', true);
        $this->assertDatabaseCount('social_publishing_posts', 10);
        foreach ($selection as $item) {
            $post = \App\Models\SocialPublishingPost::where('public_id', $item['post_id'])->firstOrFail();
            $this->assertSame($item['expected_revision'], $post->revision());
            $this->assertSame($item['scheduled_at'], $post->scheduled_at->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'));
            $this->assertSame($admin->id, $post->published_by);
            $this->assertNull($post->attempted_at);
            $this->assertNull($post->remote_id);
            $this->assertNull($post->published_at);
        }
        $status = $ok('get_social_post_status', ['post_id' => $selection[0]['post_id']]);
        $this->assertSame('scheduled', $status['status']);
        $this->assertSame(10, $ok('list_social_posts', ['status' => 'scheduled', 'limit' => 10])['total']);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        config()->set('mcp.oauth_social_schedule_rehearsal', false);
        $call('schedule_social_posts', ['approval_code' => $approval])->assertForbidden();
        $rpc($grants[3], 'tools/list')->assertOk()->assertJsonCount(52, 'result.tools');
    }
}
