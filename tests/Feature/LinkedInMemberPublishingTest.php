<?php

namespace Tests\Feature;

use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class LinkedInMemberPublishingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(?User $user=null): User
    {
        $user ??= User::factory()->create(['role'=>'admin']);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at'=>time()]);
        return $user;
    }

    private function configureOAuth(): void
    {
        config()->set('cache.default','array');
        config()->set('social-page-oauth.enabled',false);
        config()->set('social-page-oauth.linkedin-member',[
            'enabled'=>true,'client_id'=>'member-client','client_secret'=>'member-secret',
            'redirect_uri'=>'https://learncambodia.example/dashboard/social-media/oauth/linkedin-member/callback',
        ]);
        Http::preventStrayRequests();
    }

    private function begin(): string
    {
        $response=$this->post(route('admin.social-media.oauth.start','linkedin-member'))->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'),PHP_URL_QUERY),$query);
        $this->assertSame('openid profile w_member_social',$query['scope']);
        $this->assertSame('member-client',$query['client_id']);
        $this->assertStringNotContainsString('member-secret',$response->headers->get('Location'));
        $this->assertSame(64,strlen($query['state']));
        return $query['state'];
    }

    private function completeMemberOAuthCallback(string $state)
    {
        return $this->get(route('admin.social-media.oauth.callback',[
            'linkedin-member','state'=>$state,'code'=>'member-code',
        ]));
    }

    private function member(User $user): SocialPublishingPage
    {
        return SocialPublishingPage::create([
            'provider'=>'linkedin-member','page_id'=>'Member_A7','name'=>'Member Example',
            'access_token'=>'member-token','connected_by'=>$user->id,'verified_at'=>now(),
            'token_expires_at'=>now()->addHour(),
        ]);
    }

    public function test_member_oauth_is_independent_and_confirms_identity_without_publishing(): void
    {
        $owner=$this->admin();
        $this->configureOAuth();
        Http::fake([
            'https://www.linkedin.com/oauth/v2/accessToken'=>Http::response([
                'access_token'=>'member-token','expires_in'=>3600,'scope'=>'openid profile w_member_social',
            ]),
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7','name'=>'Member Example']),
        ]);
        $this->get(route('admin.social-media.connect'))->assertOk()->assertSee('Connect LinkedIn personal profile');
        $this->completeMemberOAuthCallback($this->begin())->assertRedirect(route('admin.social-media.oauth.choose'));
        $this->assertDatabaseCount('social_publishing_pages',0);
        $this->get(route('admin.social-media.oauth.choose'))->assertOk()->assertSee('Member Example')
            ->assertDontSee('member-token')->assertHeader('Referrer-Policy','no-referrer');
        $this->post(route('admin.social-media.oauth.save'),['page_ids'=>['Member_A7']])
            ->assertRedirect(route('admin.social-media.index'));
        $member=SocialPublishingPage::sole();
        $this->assertSame('linkedin-member',$member->provider);
        $this->assertSame($owner->id,$member->connected_by);
        $this->assertSame('Member_A7',$member->page_id);
        $this->assertSame('member-token',$member->access_token);
        $this->assertNotSame('member-token',DB::table('social_publishing_pages')->value('access_token'));
        $this->assertTrue($member->connected());
        $this->assertFalse($member->publishable());
        $this->assertDatabaseCount('social_publishing_posts',0);
        $this->post(route('admin.social-media.oauth.save'),['page_ids'=>['Member_A7']])->assertSessionHasErrors('connection');
        Http::assertSentCount(3);
        $this->travel(61)->minutes();
        $this->assertFalse($member->fresh()->connected());
    }

    public function test_member_oauth_rejects_wrong_state_and_manual_profile_submission(): void
    {
        $this->admin();
        $this->configureOAuth();
        Http::fake();
        $this->begin();
        $this->completeMemberOAuthCallback(str_repeat('0',64))->assertSessionHasErrors('connection');
        $this->post(route('admin.social-media.pages.store'),[
            'provider'=>'linkedin-member','page_id'=>'Member_A7','password'=>'member-token',
        ])->assertSessionHasErrors('connection');
        $this->assertDatabaseCount('social_publishing_pages',0);
        Http::assertNothingSent();
    }

    public function test_profile_owner_only_and_explicit_confirmed_publication(): void
    {
        $owner=$this->admin();
        $member=$this->member($owner);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7','name'=>'Member Example']),
            'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201,['X-Restli-Id'=>'urn:li:share:123']),
        ]);
        $this->post(route('admin.social-media.posts.store'),[
            'page_ids'=>[$member->id],'body'=>'Learning update https://learncambodia.com',
        ])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $publish=route('admin.social-media.posts.publish',$post);
        $payload=['confirm'=>'1','revision'=>$post->revision()];
        $this->post($publish,$payload)->assertForbidden();
        config()->set('social-publishing.enabled',true);
        $this->post($publish,$payload)->assertStatus(409);
        config()->set('social-publishing.linkedin_member_enabled',true);
        $this->admin();
        $this->get(route('admin.social-media.index'))->assertOk()->assertDontSee('Member Example');
        $this->post(route('admin.social-media.posts.store'),['page_ids'=>[$member->id],'body'=>'Not mine'])->assertNotFound();
        $this->get(route('admin.social-media.posts.review',$post))->assertNotFound();
        $this->patch(route('admin.social-media.posts.update',$post),['body'=>'Not mine'])->assertNotFound();
        $this->post($publish,$payload)->assertNotFound();
        $this->delete(route('admin.social-media.pages.disconnect',$member))->assertNotFound();
        Http::assertNothingSent();
        $this->admin($owner);
        $this->post($publish,['revision'=>$post->revision()])->assertSessionHasErrors('confirm');
        $this->post($publish,$payload)->assertRedirect();
        $this->assertSame('published',$post->fresh()->status);
        $this->assertSame('urn:li:share:123',$post->fresh()->remote_id);
        $this->assertNotNull($post->fresh()->publishedUrl());
        $this->post($publish,$payload)->assertStatus(409);
        Http::assertSentCount(2);
        Http::assertSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/v2/ugcPosts'
            && $r['author']==='urn:li:person:Member_A7'
            && $r['specificContent']['com.linkedin.ugc.ShareContent']['shareCommentary']['text']===$post->body);
    }

    public function test_member_media_is_rejected_and_mismatched_identity_never_posts(): void
    {
        $member=$this->member($this->admin());
        config()->set('social-publishing.enabled',true);
        config()->set('social-publishing.linkedin_member_enabled',true);
        Http::preventStrayRequests();
        Http::fake(['https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Different','name'=>'Different Member'])]);
        $this->post(route('admin.social-media.posts.store'),[
            'page_ids'=>[$member->id],'body'=>'Photo','photos'=>[UploadedFile::fake()->image('photo.jpg')],
        ])->assertSessionHasErrors('body');
        $this->assertDatabaseCount('social_publishing_posts',0);
        Http::assertNothingSent();
        $this->post(route('admin.social-media.posts.store'),['page_ids'=>[$member->id],'body'=>'Text'])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $this->post(route('admin.social-media.posts.publish',$post),['confirm'=>'1','revision'=>$post->revision()])->assertRedirect();
        $this->assertSame('rejected',$post->fresh()->status);
        Http::assertSentCount(1);
    }
}
