<?php

namespace Tests\Feature;

use App\Models\SocialPublishingPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SocialPageOAuthTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin']))
            ->withSession(['auth.password_confirmed_at'=>time()]);
        config()->set('cache.default','array');
        config()->set('social-page-oauth.enabled',true);
        foreach (['facebook','linkedin'] as $provider) {
            config()->set('social-page-oauth.'.$provider,[
                'client_id'=>'test-client','client_secret'=>'test-secret',
                'redirect_uri'=>'https://learncambodia.example/dashboard/social-media/oauth/'.$provider.'/callback',
            ]);
        }
        Http::preventStrayRequests();
    }

    private function begin(string $provider): string
    {
        $res=$this->post(route('admin.social-media.oauth.start',$provider))->assertRedirect();
        parse_str(parse_url($res->headers->get('Location'),PHP_URL_QUERY),$query);
        $this->assertSame('code',$query['response_type']);
        $this->assertStringNotContainsString('test-secret',$res->headers->get('Location'));
        $this->assertSame(64,strlen($query['state']));
        $this->assertStringNotContainsString('w_member_social',$query['scope']);
        return $query['state'];
    }

    private function completePageOAuthCallback(string $provider,string $state)
    {
        return $this->get(route('admin.social-media.oauth.callback',[$provider,'state'=>$state,'code'=>'test-code']));
    }

    public function test_facebook_discovery_filters_tasks_requires_selection_and_preserves_encryption(): void
    {
        $this->administrator();
        Http::fake([
            'https://graph.facebook.com/*/oauth/access_token*'=>Http::sequence()->push(['access_token'=>'short-user-token'])->push(['access_token'=>'long-user-token']),
            'https://graph.facebook.com/*/me/accounts*'=>Http::response(['data'=>[
                ['id'=>'123','name'=>'Learning Page','tasks'=>['CREATE_CONTENT'],'access_token'=>'page-token'],
                ['id'=>'456','name'=>'Read only Page','tasks'=>['ANALYZE'],'access_token'=>'read-only-token'],
            ]]),
            'https://graph.facebook.com/*/me?*'=>Http::response(['id'=>'123','name'=>'Learning Page','category'=>'Education']),
        ]);
        $state=$this->begin('facebook');
        $this->completePageOAuthCallback('facebook',$state)->assertRedirect(route('admin.social-media.oauth.choose'));
        $this->assertDatabaseCount('social_publishing_pages',0);
        $this->get(route('admin.social-media.oauth.choose'))->assertOk()->assertSee('Learning Page')
            ->assertDontSee('Read only Page')->assertDontSee('page-token')->assertHeader('Referrer-Policy','no-referrer');
        $key=session('social-page-oauth.pick');
        $this->assertIsString(Cache::get($key));
        $this->assertStringNotContainsString('page-token',Cache::get($key));
        $this->post(route('admin.social-media.oauth.save'),['page_ids'=>['123']])->assertRedirect(route('admin.social-media.index'));
        $page=SocialPublishingPage::sole();
        $this->assertSame('page-token',$page->access_token);
        $this->assertNotSame('page-token',DB::table('social_publishing_pages')->value('access_token'));
        $this->assertTrue($page->connected());
        $this->assertNull(Cache::get($key));
        $this->assertDatabaseCount('social_publishing_posts',0);
        $this->post(route('admin.social-media.oauth.save'),['page_ids'=>['123']])->assertSessionHasErrors('connection');
        Http::assertSentCount(4);
    }

    public function test_linkedin_organization_selection_tracks_expiry_and_rejects_personal_destinations(): void
    {
        $this->administrator();
        Http::fake([
            'https://www.linkedin.com/oauth/v2/accessToken'=>Http::response(['access_token'=>'org-token','expires_in'=>3600]),
            'https://api.linkedin.com/rest/organizationAcls*'=>Http::response(['elements'=>[
                ['organizationTarget'=>'urn:li:organization:789','role'=>'ADMINISTRATOR','state'=>'APPROVED'],
                ['organizationTarget'=>'urn:li:organization:456','role'=>'ADMINISTRATOR','state'=>'REQUESTED'],
                ['organizationTarget'=>'urn:li:person:123','role'=>'ADMINISTRATOR','state'=>'APPROVED'],
            ]]),
            'https://api.linkedin.com/rest/organizations/789'=>Http::response(['id'=>789,'localizedName'=>'Learning Organization']),
        ]);
        $this->completePageOAuthCallback('linkedin',$this->begin('linkedin'))->assertRedirect(route('admin.social-media.oauth.choose'));
        $this->get(route('admin.social-media.oauth.choose'))->assertOk()->assertSee('Learning Organization')->assertDontSee('org-token');
        $this->post(route('admin.social-media.oauth.save'),['page_ids'=>['789']])->assertRedirect(route('admin.social-media.index'));
        $page=SocialPublishingPage::sole();
        $this->assertSame('linkedin',$page->provider);
        $this->assertTrue($page->connected());
        $this->assertNotNull($page->token_expires_at);
        $this->travel(61)->minutes();
        $this->assertFalse($page->fresh()->connected());
        $this->travelBack();
        Http::assertSentCount(5);
        $this->assertDatabaseCount('social_publishing_posts',0);
    }

    public function test_state_mismatch_expiry_replay_and_unconfigured_routes_do_not_contact_provider(): void
    {
        $this->administrator();
        Http::fake();
        $state=$this->begin('facebook');
        $this->completePageOAuthCallback('facebook',str_repeat('0',64))->assertSessionHasErrors('connection');
        $this->completePageOAuthCallback('facebook',$state)->assertSessionHasErrors('connection');
        $state=$this->begin('linkedin');
        $this->travel(11)->minutes();
        $this->completePageOAuthCallback('linkedin',$state)->assertSessionHasErrors('connection');
        $this->travelBack();
        config()->set('social-page-oauth.enabled',false);
        $this->post(route('admin.social-media.oauth.start','facebook'))->assertNotFound();
        $this->assertDatabaseCount('social_publishing_pages',0);
        Http::assertNothingSent();
    }

    public function test_unlisted_page_cannot_be_connected_and_student_cannot_start_oauth(): void
    {
        $this->administrator();
        Http::fake([
            'https://www.linkedin.com/oauth/v2/accessToken'=>Http::response(['access_token'=>'org-token','expires_in'=>3600]),
            'https://api.linkedin.com/rest/organizationAcls*'=>Http::response(['elements'=>[
                ['organizationTarget'=>'urn:li:organization:789','role'=>'ADMINISTRATOR','state'=>'APPROVED'],
            ]]),
            'https://api.linkedin.com/rest/organizations/789'=>Http::response(['id'=>789,'localizedName'=>'Learning Organization']),
        ]);
        $this->completePageOAuthCallback('linkedin',$this->begin('linkedin'))->assertRedirect(route('admin.social-media.oauth.choose'));
        $this->post(route('admin.social-media.oauth.save'),['page_ids'=>['999']])->assertSessionHasErrors('connection');
        $this->assertDatabaseCount('social_publishing_pages',0);
        Http::assertSentCount(3);
        $this->actingAs(User::factory()->create(['role'=>'student']))
            ->post(route('admin.social-media.oauth.start','linkedin'))->assertForbidden();
    }

    public function test_user_token_discovery_works_without_native_oauth_and_reconnects_existing_page(): void
    {
        $this->administrator();
        config()->set('social-page-oauth.enabled',false);
        config()->set('social-page-oauth.facebook',[]);
        $old=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Learning Page','access_token'=>'old-page-token','verified_at'=>now()]);
        Http::fake([
            'https://graph.facebook.com/*/me/accounts*'=>Http::response(['data'=>[
                ['id'=>'123','name'=>'Learning Page','tasks'=>['CREATE_CONTENT'],'access_token'=>'new-page-token'],
                ['id'=>'456','name'=>'Read only Page','tasks'=>['ANALYZE'],'access_token'=>'readonly-token'],
            ]]),
            'https://graph.facebook.com/*/me?*'=>Http::response(['id'=>'123','name'=>'Learning Page','category'=>'Education']),
        ]);
        $this->post(route('admin.social-media.facebook.discover'),['password'=>'temporary-user-token'])->assertRedirect(route('admin.social-media.oauth.choose'));
        $this->assertSame('old-page-token',$old->fresh()->access_token);
        $key=session('social-page-oauth.pick');
        $this->assertIsString(Cache::get($key));
        $this->assertStringNotContainsString('new-page-token',Cache::get($key));
        $this->assertStringNotContainsString('temporary-user-token',Cache::get($key));
        $this->get(route('admin.social-media.oauth.choose'))->assertOk()->assertSee('Learning Page')->assertDontSee('Read only Page')->assertDontSee('new-page-token')->assertDontSee('temporary-user-token');
        $this->post(route('admin.social-media.oauth.save'),['page_ids'=>['123']])->assertRedirect(route('admin.social-media.index'));
        $this->assertSame('new-page-token',$old->fresh()->access_token);
        $this->assertDatabaseCount('social_publishing_pages',1);
        $this->assertDatabaseCount('social_publishing_posts',0);
        $this->assertNull(Cache::get($key));
        Http::assertSentCount(2);
    }

    public function test_expired_user_token_does_not_change_existing_pages_or_flash_secrets(): void
    {
        $this->administrator();
        config()->set('social-page-oauth.enabled',false);
        Http::fake(['https://graph.facebook.com/*/me/accounts*'=>Http::response(['error'=>['code'=>190,'message'=>'private-provider-message']],400)]);
        $old=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Learning Page','access_token'=>'old-page-token','verified_at'=>now()]);
        $this->post(route('admin.social-media.facebook.discover'),['password'=>'expired-user-token'])->assertRedirect(route('admin.social-media.connect'))->assertSessionHasErrors('connection');
        $this->assertStringContainsString('Access token rejected',session('errors')->first('connection'));
        $this->assertStringNotContainsString('private-provider-message',session('errors')->first('connection'));
        $this->assertNull(session('social-page-oauth.pick'));
        $this->assertNull(session('_old_input.password'));
        $this->assertSame('old-page-token',$old->fresh()->access_token);
        Http::assertSentCount(1);
    }
}
