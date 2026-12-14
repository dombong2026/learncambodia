<?php

namespace Tests\Feature;

use App\Models\McpOAuthUser;
use App\Models\User;
use App\Support\McpOAuthDraftScopePolicy;
use App\Support\McpOAuthIndependentSocialClient as Social;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

final class McpOAuthSharedCallbackTest extends TestCase
{
    use RefreshDatabase;

    private const LEGACY_RESOURCE = 'https://learncambodia.com/api/mcp/oauth';
    private const LEGACY_CALLBACK = 'https://chatgpt.com/connector/oauth/shared_fixture_callback';
    private const SOCIAL_CALLBACK = self::LEGACY_CALLBACK;
    private const OTHER_CALLBACK = 'https://chatgpt.com/connector/oauth/other_fixture_callback';

    public function test_independent_client_closed_by_default(): void
    {
        $this->assertFalse(config('mcp-social-oauth.rehearsal'));
        $this->assertFalse(config('mcp-social-oauth.production_accepted'));
        $this->assertFalse(config('mcp-social-oauth.production_enabled'));
        $this->assertFalse(config('mcp-social-oauth.shared_callback_rehearsal'));
        $this->assertFalse(config('mcp-social-oauth.shared_callback_production_accepted'));
        $this->assertFalse(Social::sharedCallbackAccepted());
        $this->assertFalse(Social::enabled());
        $this->getJson('/.well-known/oauth-protected-resource/api/mcp/social-oauth')->assertNotFound();
        $this->postJson('/api/mcp/social-oauth', ['jsonrpc'=>'2.0','id'=>1,'method'=>'ping'])->assertNotFound();
    }

    public function test_signed_independent_clients_consent_resource_and_refresh_isolation(): void
    {
        $this->withoutVite();
        $this->assertTrue($this->app->environment('testing'));
        $key = openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
        $this->assertNotFalse($key);
        $this->assertTrue(openssl_pkey_export($key, $private));
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);
        config()->set(['passport.private_key'=>$private,'passport.public_key'=>$details['key']]);

        $admin = User::factory()->create(['role'=>User::ROLE_ADMIN,'email_verified_at'=>now()]);
        $admin->forceFill(['two_factor_secret'=>encrypt('TEST-ONLY-BASE32-SECRET'),'two_factor_confirmed_at'=>now()])->save();
        $owner = McpOAuthUser::query()->findOrFail($admin->id);
        $makeClient = fn ($name, $callback) => (string) app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            name: $name, redirectUris: [$callback], confidential: false, user: $owner,
        )->getKey();
        $legacy = $makeClient('Legacy fixture', self::LEGACY_CALLBACK);
        $social = $makeClient('Social fixture', self::SOCIAL_CALLBACK);
        $this->assertNotSame($legacy, $social);
        config()->set([
            'mcp.gateway_enabled'=>true,'mcp.oauth_provider_staging_enabled'=>true,
            'mcp.oauth_ready'=>true,'mcp.oauth_provider_accepted'=>true,
            // Public discovery has its own explicit nonproduction acceptance switch.
            'mcp.oauth_discovery_enabled'=>true,
            'mcp.oauth_resource'=>self::LEGACY_RESOURCE,'mcp.oauth_client_id'=>$legacy,
            'mcp.oauth_redirect_uri'=>self::LEGACY_CALLBACK,'mcp.remote_writes_enabled'=>false,
            'mcp.oauth_draft_writes_accepted'=>true,'mcp.oauth_draft_writes_enabled'=>true,
            'mcp.oauth_draft_scope_issuance_enabled'=>true,
            'mcp.oauth_native_course_builder_rehearsal'=>true,'mcp.oauth_draft_media_rehearsal'=>true,
            'mcp.oauth_curriculum_edit_rehearsal'=>true,'mcp.oauth_assessment_rehearsal'=>true,
            'mcp.oauth_assessment_media_rehearsal'=>true,'mcp.oauth_assessment_advanced_rehearsal'=>true,
            'mcp.oauth_assessment_audio_rehearsal'=>true,'mcp.oauth_assessment_guest_rehearsal'=>true,
            'guest-assessment.rehearsal'=>true,
            'mcp-social-oauth.client_id'=>$social,'mcp-social-oauth.redirect_uri'=>self::SOCIAL_CALLBACK,
        ]);
        foreach (['read','draft','media','schedule'] as $family) {
            config()->set('mcp.oauth_social_'.$family.'_rehearsal', true);
        }
        Passport::tokensCan(McpOAuthDraftScopePolicy::scopes());
        $educational = array_values(array_diff(array_keys(McpOAuthDraftScopePolicy::scopes()), array_slice(Social::SCOPES, 1)));
        $this->assertCount(10, $educational);
        $this->assertFalse(Social::enabled());
        $this->getJson('/.well-known/oauth-protected-resource/api/mcp/social-oauth')->assertNotFound();
        config()->set('mcp-social-oauth.rehearsal', true);
        $this->assertFalse(Social::enabled());
        config()->set('mcp-social-oauth.shared_callback_rehearsal', true);
        $this->assertTrue(Social::enabled());
        $this->assertFalse(\App\Support\McpOAuthIndependentSocialDispatcher::enabled());
        \Illuminate\Support\Facades\Http::fake();

        $originalMetadata = $this->getJson('/.well-known/oauth-protected-resource')->assertOk()->json();
        $this->assertSame(self::LEGACY_RESOURCE, $originalMetadata['resource']);
        $this->assertCount(14, $originalMetadata['scopes_supported']);
        $this->getJson('/.well-known/oauth-protected-resource/api/mcp/social-oauth')->assertOk()
            ->assertJsonPath('resource', Social::RESOURCE)->assertJsonPath('scopes_supported', Social::SCOPES);
        $this->postJson('/api/mcp/social-oauth', ['jsonrpc'=>'2.0','id'=>1,'method'=>'ping'])
            ->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.Social::METADATA.'", scope="'.implode(' ', Social::SCOPES).'"');

        $query = function (string $client, string $callback, string $resource, array $scopes): array {
            $verifier = bin2hex(random_bytes(32));
            return ['client_id'=>$client,'redirect_uri'=>$callback,'response_type'=>'code',
                'scope'=>implode(' ', $scopes),'state'=>bin2hex(random_bytes(16)),
                'code_challenge_method'=>'S256','code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),
                'resource'=>$resource, 'fixture_verifier'=>$verifier];
        };
        $consent = function (array $q) use ($admin) {
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization'=>'']);
            $this->actingAs($admin,'web')->withSession(['auth.password_confirmed_at'=>time()]);
            unset($q['fixture_verifier']);
            return $this->get('/mcp/oauth/authorize?'.http_build_query($q));
        };
        $token = function (array $q) use ($consent) {
            $page = $consent($q)->assertOk();
            if ($q['resource'] === Social::RESOURCE) {
                $page->assertSee('Authorize social access')->assertSee('Independent social authorization only');
            }
            preg_match('/name="auth_token" value="([^"]+)"/', $page->getContent(), $matches);
            preg_match('/name="_token" value="([^"]+)"/', $page->getContent(), $csrf);
            $approved = $this->post('/mcp/oauth/authorize', ['state'=>$q['state'],'client_id'=>$q['client_id'],
                'auth_token'=>$matches[1],'_token'=>$csrf[1]])->assertRedirect();
            parse_str(parse_url($approved->headers->get('Location'), PHP_URL_QUERY) ?? '', $parameters);
            $this->assertSame($q['state'], $parameters['state'] ?? null);
            return $this->postJson('/api/mcp/oauth/token', [
                'grant_type'=>'authorization_code','client_id'=>$q['client_id'],'code'=>$parameters['code'],
                'redirect_uri'=>$q['redirect_uri'],'code_verifier'=>$q['fixture_verifier'],'resource'=>$q['resource'],
            ])->assertOk()->json();
        };
        $this->assertFalse(Social::permits([...Social::SCOPES,'mcp:write'],$admin));
        $this->assertFalse(Social::permits([...Social::SCOPES,'*'],$admin));
        $this->assertFalse(Social::permits(Social::SCOPES,User::factory()->create()));
        $this->assertFalse(Social::permits(Social::SCOPES,User::factory()->create(['role'=>User::ROLE_ADMIN,'email_verified_at'=>now()])));
        $consent($query($social,self::SOCIAL_CALLBACK,self::LEGACY_RESOURCE,Social::SCOPES))->assertStatus(400);
        $consent($query($legacy,self::LEGACY_CALLBACK,Social::RESOURCE,Social::SCOPES))->assertStatus(400);
        $consent($query($social,self::OTHER_CALLBACK,Social::RESOURCE,Social::SCOPES))->assertStatus(400);
        $consent($query($social,self::SOCIAL_CALLBACK,Social::RESOURCE,$educational))->assertStatus(400);
        $consent($query($social,self::SOCIAL_CALLBACK,Social::RESOURCE,[...Social::SCOPES,'mcp:write']))->assertStatus(400);

        // An authorization code issued to the social client cannot be exchanged
        // with the original client, even when the latter's own pair is valid.
        $cross = $query($social,self::SOCIAL_CALLBACK,Social::RESOURCE,Social::SCOPES);
        $page = $consent($cross)->assertOk();
        preg_match('/name="auth_token" value="([^"]+)"/', $page->getContent(), $matches);
        preg_match('/name="_token" value="([^"]+)"/', $page->getContent(), $csrf);
        $approved = $this->post('/mcp/oauth/authorize', ['state'=>$cross['state'],'client_id'=>$social,
            'auth_token'=>$matches[1],'_token'=>$csrf[1]])->assertRedirect();
        parse_str(parse_url($approved->headers->get('Location'), PHP_URL_QUERY) ?? '', $parameters);
        $this->postJson('/api/mcp/oauth/token', [
            'grant_type'=>'authorization_code','client_id'=>$legacy,'code'=>$parameters['code'],
            'redirect_uri'=>self::LEGACY_CALLBACK,'code_verifier'=>$cross['fixture_verifier'],'resource'=>self::LEGACY_RESOURCE,
        ])->assertStatus(400);
        $this->assertSame(0, DB::table('mcp_oauth_token_audiences')->count());

        // An overlapping browser flow replaces the one pending consent. A stale
        // form or a substituted state/client must not approve the newer request.
        $form = function (array $q) use ($consent): array {
            $page = $consent($q)->assertOk();
            $this->assertSame(1, preg_match('/name="auth_token" value="([^"]+)"/', $page->getContent(), $matches));
            $this->assertSame(1, preg_match('/name="_token" value="([^"]+)"/', $page->getContent(), $csrf));
            return ['state'=>$q['state'], 'client_id'=>$q['client_id'], 'auth_token'=>$matches[1], '_token'=>$csrf[1]];
        };
        $old = $form($query($legacy,self::LEGACY_CALLBACK,self::LEGACY_RESOURCE,$educational));
        $new = $form($query($social,self::SOCIAL_CALLBACK,Social::RESOURCE,Social::SCOPES));
        $this->assertNotSame($old['auth_token'], $new['auth_token']);
        $this->post('/mcp/oauth/authorize',$old)->assertStatus(400);
        $this->post('/mcp/oauth/authorize',$new)->assertStatus(400);
        $this->travel(61)->seconds();
        $new = $form($query($social,self::SOCIAL_CALLBACK,Social::RESOURCE,Social::SCOPES));
        $this->post('/mcp/oauth/authorize',array_replace($new,['client_id'=>$legacy]))->assertStatus(400);
        $new = $form($query($social,self::SOCIAL_CALLBACK,Social::RESOURCE,Social::SCOPES));
        $this->post('/mcp/oauth/authorize',array_replace($new,['state'=>bin2hex(random_bytes(16))]))->assertStatus(400);
        $this->assertSame(0, DB::table('mcp_oauth_token_audiences')->count());
        $this->travel(61)->seconds();

        // Wrong verifier and cross-client code exchange, in the reverse direction.
        $q = $query($legacy,self::LEGACY_CALLBACK,self::LEGACY_RESOURCE,$educational);
        $formData = $form($q);
        $approved = $this->post('/mcp/oauth/authorize',$formData)->assertRedirect();
        parse_str(parse_url($approved->headers->get('Location'), PHP_URL_QUERY) ?? '', $parameters);
        $this->assertSame($q['state'],$parameters['state']);
        $this->post('/mcp/oauth/authorize',$formData)->assertStatus(400);
        $payload = ['grant_type'=>'authorization_code','client_id'=>$legacy,'code'=>$parameters['code'],
            'redirect_uri'=>self::LEGACY_CALLBACK,'resource'=>self::LEGACY_RESOURCE,'code_verifier'=>$q['fixture_verifier']];
        $this->postJson('/api/mcp/oauth/token',array_replace($payload,['client_id'=>$social,'resource'=>Social::RESOURCE]))->assertStatus(400);
        $this->postJson('/api/mcp/oauth/token',array_replace($payload,['code_verifier'=>str_repeat('Z',64)]))->assertStatus(400);
        $this->assertSame(0, DB::table('mcp_oauth_token_audiences')->count());
        $this->postJson('/api/mcp/oauth/token',$payload)->assertOk();
        $this->postJson('/api/mcp/oauth/token',$payload)->assertStatus(400);

        $legacyGrant = $token($query($legacy,self::LEGACY_CALLBACK,self::LEGACY_RESOURCE,$educational));
        $socialGrant = $token($query($social,self::SOCIAL_CALLBACK,Social::RESOURCE,Social::SCOPES));
        $this->assertNotSame($legacyGrant['access_token'],$socialGrant['access_token']);
        $this->assertDatabaseHas('mcp_oauth_token_audiences',['client_id'=>$legacy,'resource'=>self::LEGACY_RESOURCE,'user_id'=>$admin->id]);
        $this->assertDatabaseHas('mcp_oauth_token_audiences',['client_id'=>$social,'resource'=>Social::RESOURCE,'user_id'=>$admin->id]);
        $this->assertDatabaseMissing('mcp_oauth_token_audiences',['client_id'=>$social,'resource'=>self::LEGACY_RESOURCE]);
        $this->assertDatabaseMissing('mcp_oauth_token_audiences',['client_id'=>$legacy,'resource'=>Social::RESOURCE]);

        $rpc = function (array $grant, string $path, string $method) {
            $this->app['auth']->forgetGuards();
            return $this->withToken($grant['access_token'])->postJson($path,['jsonrpc'=>'2.0','id'=>1,'method'=>$method]);
        };
        $legacyCatalog = $rpc($legacyGrant,'/api/mcp/oauth','tools/list')->assertOk()->json('result.tools');
        $this->assertCount(54,$legacyCatalog);
        $rpc($socialGrant,'/api/mcp/social-oauth','ping')->assertOk();
        $rpc($socialGrant,'/api/mcp/social-oauth','tools/call')->assertForbidden();
        $rpc($legacyGrant,'/api/mcp/social-oauth','ping')->assertForbidden();
        $rpc($socialGrant,'/api/mcp/oauth','tools/list')->assertForbidden();
        DB::table('mcp_oauth_token_audiences')->where('client_id',$social)
            ->update(['resource'=>self::LEGACY_RESOURCE]);
        $rpc($socialGrant,'/api/mcp/social-oauth','ping')->assertForbidden();
        $rpc($socialGrant,'/api/mcp/oauth','tools/list')->assertForbidden();
        DB::table('mcp_oauth_token_audiences')->where('client_id',$social)
            ->update(['resource'=>Social::RESOURCE]);

        $refresh = function (array $grant, string $client, string $resource, ?string $scope = null) {
            $this->app['auth']->forgetGuards();
            $this->withHeaders(['Authorization'=>'']);
            $payload = ['grant_type'=>'refresh_token','client_id'=>$client,
                'refresh_token'=>$grant['refresh_token'],'resource'=>$resource];
            if ($scope !== null) {
                $payload['scope'] = $scope;
            }
            return $this->postJson('/api/mcp/oauth/token',$payload);
        };
        $refresh($socialGrant,$legacy,self::LEGACY_RESOURCE)->assertStatus(400);
        $refresh($legacyGrant,$social,Social::RESOURCE)->assertStatus(400);
        $refresh($socialGrant,$social,self::LEGACY_RESOURCE)->assertStatus(400);
        $refresh($socialGrant,$social,Social::RESOURCE,'mcp:read')->assertStatus(400);
        $renewed = $refresh($socialGrant,$social,Social::RESOURCE)->assertOk()->json();
        $rpc($renewed,'/api/mcp/social-oauth','ping')->assertOk();
        $rpc($legacyGrant,'/api/mcp/oauth','tools/list')->assertOk()->assertJsonPath('result.tools',$legacyCatalog);

        // Simulate the next request window after the rapid isolation probes.
        // Keep the real throttling middleware and token lifetimes in effect.
        $this->travel(61)->seconds();

        config()->set('mcp-social-oauth.client_id',$legacy);
        $this->assertFalse(Social::enabled());
        $consent($query($legacy,self::LEGACY_CALLBACK,self::LEGACY_RESOURCE,$educational))->assertOk();
        config()->set('mcp-social-oauth.client_id',$social);
        config()->set('mcp-social-oauth.shared_callback_rehearsal',false);
        $this->assertFalse(Social::enabled());
        config()->set('mcp-social-oauth.shared_callback_rehearsal',true);
        $this->assertTrue(Social::enabled());
        config()->set('mcp-social-oauth.rehearsal',false);
        $rpc($renewed,'/api/mcp/social-oauth','ping')->assertNotFound();
        $rpc($legacyGrant,'/api/mcp/oauth','tools/list')->assertOk()->assertJsonPath('result.tools',$legacyCatalog);
        $this->assertSame(0,DB::table('social_publishing_posts')->count());
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }
}
