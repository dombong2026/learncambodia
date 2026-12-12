<?php

namespace Tests\Feature;

use App\Models\McpOAuthUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

final class McpOAuthSocialMediaIntegrationTest extends TestCase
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

    public function test_signed_media_grant_preserves_50_definitions_and_append_only_snapshots(): void
    {
        $this->configureEphemeralPassportKeys();
        $client = $this->setupClient();
        $policy = \App\Support\McpOAuthDraftScopePolicy::class;
        $mediaAuth = \App\Support\McpOAuthSocialMediaAuthorization::class;
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $admin->forceFill(['two_factor_secret' => encrypt('TEST-ONLY-BASE32-SECRET'), 'two_factor_confirmed_at' => now()])->save();
        $draftScopes = ['mcp:read', 'mcp:social-read', 'mcp:social-draft'];
        $scopes = [...$draftScopes, $mediaAuth::SCOPE];
        $this->assertFalse($mediaAuth::enabled());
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
        config()->set(['mcp.oauth_social_read_rehearsal' => true, 'mcp.oauth_social_draft_rehearsal' => true]);
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Http::fake();
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        Passport::tokensCan($policy::scopes());
        $draftToken = $issue($draftScopes)['access_token'];
        $before = $rpc($draftToken, 'tools/list')->assertOk()->json('result.tools');
        $this->assertCount(50, $before);
        $this->assertArrayNotHasKey($mediaAuth::SCOPE, $policy::scopes());
        $rpc($draftToken, 'tools/call', ['name' => 'list_social_featured_media', 'arguments' => ['kind' => 'article']])
            ->assertJsonPath('result.isError', true);
        config()->set('mcp.oauth_social_media_rehearsal', true);
        Passport::tokensCan($policy::scopes());
        $this->assertTrue($policy::permitsIssuedScopes($scopes, $admin));
        foreach ([['mcp:read', $mediaAuth::SCOPE], [...$scopes, 'mcp:write'], [...$scopes, '*'], [...$scopes, $mediaAuth::SCOPE]] as $bad) {
            $this->assertFalse($policy::permitsIssuedScopes($bad, $admin));
            $this->assertFalse($policy::permitsAuthorization(implode(' ', $bad), $admin));
        }
        $after = $rpc($draftToken, 'tools/list')->assertOk()->json('result.tools');
        $this->assertCount(52, $after);
        $this->assertSame($before, array_slice($after, 0, 50));
        $this->assertSame(['list_social_featured_media', 'attach_social_post_media'], array_column(array_slice($after, 50), 'name'));
        foreach (array_slice($after, 50) as $definition) {
            $this->assertSame([['type' => 'oauth2', 'scopes' => $scopes]], $definition['securitySchemes']);
        }
        $rpc($draftToken, 'tools/call', ['name' => 'attach_social_post_media', 'arguments' => []])->assertForbidden();
        $this->travel(61)->seconds();
        $token = $issue($scopes)['access_token'];
        $this->assertSame($after, $rpc($token, 'tools/list')->assertOk()->json('result.tools'));
        $call = fn (string $name, array $args) => $rpc($token, 'tools/call', ['name' => $name, 'arguments' => $args]);

        $cover = function (string $name, int $width) use ($admin, $disk) {
            $upload = \Illuminate\Http\UploadedFile::fake()->image($name.'.png', $width, 90);
            $bytes = file_get_contents($upload->getRealPath());
            $path = 'editor-media/'.$name.'.png';
            $disk->put($path, $bytes);
            return \App\Models\EditorMedia::create(['context' => 'library', 'uploaded_by' => $admin->id,
                'path' => $path, 'mime' => 'image/png', 'size' => strlen($bytes), 'original_name' => $name.'.png']);
        };
        $article = function ($media, string $slug, string $status = 'published') use ($admin) {
            return \App\Models\ContentEntry::create(['type' => 'post', 'title' => $slug, 'slug' => $slug,
                'status' => $status, 'published_at' => now(), 'created_by' => $admin->id, 'body' => 'Article',
                'featured_kind' => 'image', 'featured_media_id' => $media->id]);
        };
        $a = $cover('fixture-a', 160);
        $b = $cover('fixture-b', 180);
        $first = $article($a, 'public-fixture-a');
        $second = $article($b, 'public-fixture-b');
        $article($a, 'unpublished-fixture', 'draft');
        $listing = $call('list_social_featured_media', ['kind' => 'article'])->assertOk()
            ->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $this->assertCount(2, $listing['items']);
        $this->assertStringNotContainsString('editor-media/', json_encode($listing));
        $this->assertDatabaseHas('mcp_action_audits', ['id' => $listing['receipt_id'], 'operation' => 'READ']);
        $refA = \App\Support\SocialFeaturedPhoto::describe('article', $first)['ref'];
        $refB = \App\Support\SocialFeaturedPhoto::describe('article', $second)['ref'];
        $this->assertContains($refA, array_column($listing['items'], 'ref'));
        $this->assertContains($refB, array_column($listing['items'], 'ref'));
        $limited = $call('list_social_featured_media', ['kind' => 'article', 'limit' => 1])
            ->assertJsonPath('result.structuredContent.has_more', true)->json('result.structuredContent');
        $this->assertCount(1, $limited['items']);
        $page = \App\Models\SocialPublishingPage::create(['provider' => 'facebook', 'page_id' => '123',
            'name' => 'QA Page', 'access_token' => 'fixture-secret', 'verified_at' => now(), 'connected_by' => $admin->id]);
        $other = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $foreign = \App\Models\SocialPublishingPage::create(['provider' => 'linkedin-member', 'page_id' => 'foreign',
            'name' => 'Foreign', 'access_token' => 'foreign-secret', 'verified_at' => now(),
            'connected_by' => $other->id, 'token_expires_at' => now()->addDay()]);
        $member = \App\Models\SocialPublishingPage::create(['provider' => 'linkedin-member', 'page_id' => 'own',
            'name' => 'Own member', 'access_token' => 'member-secret', 'verified_at' => now(),
            'connected_by' => $admin->id, 'token_expires_at' => now()->addDay()]);
        $make = fn ($destination, $author) => \App\Models\SocialPublishingPost::create([
            'public_id' => (string) \Illuminate\Support\Str::ulid(), 'social_publishing_page_id' => $destination->id,
            'created_by' => $author->id, 'body' => 'Fixture only', 'status' => 'draft']);
        $post = $make($page, $admin);
        $foreignPost = $make($foreign, $admin);
        $otherPost = $make($page, $other);
        $memberPost = $make($member, $admin);
        $payload = fn ($p, array $refs) => ['request_id' => (string) \Illuminate\Support\Str::uuid(),
            'post_id' => $p->public_id, 'expected_revision' => $p->revision(), 'media_refs' => $refs];
        $args = $payload($post, [$refA]);
        $attached = $call('attach_social_post_media', $args)->assertOk()->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $this->assertSame('draft', $attached['status']);
        $this->assertSame(1, $attached['photo_count']);
        $this->assertNotSame($args['expected_revision'], $attached['revision']);
        $this->assertDatabaseHas('mcp_action_audits', ['id' => $args['request_id'], 'operation' => 'UPDATE']);
        $post->refresh();
        $this->assertSame($disk->get($a->path), app(\App\Support\SocialPostPhotos::class)->bytes($post->photos[0]));
        $old = $post->photos;
        $call('attach_social_post_media', $args)->assertJsonPath('result.structuredContent.replayed', true);
        $this->assertSame($old, $post->fresh()->photos);
        $call('attach_social_post_media', array_replace($args, ['media_refs' => [$refB]]))
            ->assertJsonPath('result.structuredContent.http_status', 409);
        $stale = $payload($post, [$refB]);
        $stale['expected_revision'] = $args['expected_revision'];
        $call('attach_social_post_media', $stale)->assertJsonPath('result.structuredContent.http_status', 409);
        $filesBefore = $disk->allFiles('editor-media/social-publishing');
        $call('attach_social_post_media', $payload($post, [$refA]))->assertJsonPath('result.structuredContent.http_status', 409);
        $this->assertSame($filesBefore, $disk->allFiles('editor-media/social-publishing'));
        $call('attach_social_post_media', $payload($post, [$refB]))->assertJsonPath('result.structuredContent.photo_count', 2);
        $post->refresh();
        $this->assertSame($old[0], $post->photos[0]);
        $this->assertSame('Fixture only', $post->body);
        $this->assertNull($post->scheduled_at);
        $this->assertNull($post->remote_id);
        foreach ([$foreignPost, $otherPost] as $private) {
            $call('attach_social_post_media', $payload($private, [$refA]))->assertJsonPath('result.structuredContent.http_status', 404);
        }
        config()->set('social-publishing.linkedin_member_images_enabled', false);
        $call('attach_social_post_media', $payload($memberPost, [$refA]))->assertJsonPath('result.structuredContent.http_status', 422);
        config()->set('social-publishing.linkedin_member_images_enabled', true);
        $call('attach_social_post_media', $payload($memberPost, [$refA, $refB]))->assertJsonPath('result.structuredContent.http_status', 422);
        $call('attach_social_post_media', $payload($memberPost, [$refA]))->assertJsonPath('result.structuredContent.photo_count', 1);

        // Native MP4 validation uses the file type signature, not a remote URL.
        $bytes = hex2bin('00000018667479706d703432000000006d70343269736f6d');
        $disk->put('editor-media/fixture.mp4', $bytes);
        $clip = \App\Models\EditorMedia::create(['context' => 'library', 'uploaded_by' => $admin->id,
            'path' => 'editor-media/fixture.mp4', 'mime' => 'video/mp4', 'size' => strlen($bytes), 'original_name' => 'fixture.mp4']);
        $videos = $call('list_social_featured_media', ['kind' => 'video'])->assertOk()->json('result.structuredContent.items');
        $this->assertCount(1, $videos);
        $videoRef = $videos[0]['ref'];
        $this->assertStringStartsWith('video:'.$clip->id.':', $videoRef);
        $call('attach_social_post_media', $payload($post, [$videoRef]))->assertJsonPath('result.structuredContent.http_status', 422);
        $videoPost = $make($page, $admin);
        $call('attach_social_post_media', $payload($videoPost, [$videoRef, $refA]))->assertJsonPath('result.structuredContent.http_status', 422);
        $call('attach_social_post_media', $payload($videoPost, [$videoRef]))->assertJsonPath('result.structuredContent.has_video', true);
        $videoPost->refresh();
        $this->assertSame($bytes, app(\App\Support\SocialPostVideo::class)->bytes($videoPost->video));
        $call('attach_social_post_media', $payload($videoPost, [$refA]))->assertJsonPath('result.structuredContent.http_status', 409);
        $videoMember = $make($member, $admin);
        config()->set('social-publishing.linkedin_member_video_enabled', false);
        $call('attach_social_post_media', $payload($videoMember, [$videoRef]))->assertJsonPath('result.structuredContent.http_status', 422);
        $post->update(['status' => 'scheduled', 'scheduled_at' => now()->addDay(), 'published_by' => $admin->id]);
        $call('attach_social_post_media', $payload($post, [$refA]))->assertJsonPath('result.structuredContent.http_status', 409);
        $this->assertSame('scheduled', $post->fresh()->status);
        $first->update(['status' => 'draft']);
        $empty = $make($page, $admin);
        $call('attach_social_post_media', $payload($empty, [$refA]))->assertJsonPath('result.structuredContent.http_status', 404);
        $this->assertNull($empty->fresh()->photos);
        $this->assertTrue($disk->exists($a->path));
        $this->assertTrue($disk->exists($clip->path));
        \Illuminate\Support\Facades\Http::assertNothingSent();
        // User intentionally guards administrator permissions against mass
        // assignment. Explicitly persist the isolated fixture's permission change.
        $admin->forceFill(['admin_permissions' => ['social-publishing']])->save();
        $restricted = $admin->fresh();
        $this->assertSame(['social-publishing'], $restricted->admin_permissions);
        $this->assertTrue(\App\Support\AdminAccess::can($restricted, 'social-publishing'));
        $this->assertFalse(\App\Support\AdminAccess::can($restricted, 'media'));
        $this->assertFalse($mediaAuth::eligible($restricted));
        $call('list_social_featured_media', ['kind' => 'article'])->assertForbidden();
        $rpc($draftToken, 'tools/list')->assertOk()->assertJsonCount(50, 'result.tools');
        $admin->forceFill(['admin_permissions' => null])->save();
        $this->assertNull($admin->fresh()->admin_permissions);
        $this->assertTrue($mediaAuth::eligible($admin->fresh()));
        config()->set('mcp.oauth_social_media_rehearsal', false);
        $call('list_social_featured_media', ['kind' => 'article'])->assertForbidden();
        $rpc($draftToken, 'tools/list')->assertOk()->assertJsonCount(50, 'result.tools');
    }
}
