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
use Illuminate\Support\Facades\Storage;
use App\Support\SocialPostPhotos;
use App\Support\LinkedInMemberPublishing;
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

    public function test_destination_table_paginates_only_accessible_connections_and_keeps_composer_complete(): void
    {
        $owner=$this->admin();
        $member=$this->member($owner);
        Http::preventStrayRequests();
        Http::fake();
        for ($i=1; $i<=12; $i++) {
            SocialPublishingPage::create([
                'provider'=>'facebook','page_id'=>(string)(1000+$i),
                'name'=>sprintf('Destination %02d',$i),'access_token'=>'private-page-token',
                'verified_at'=>now(),'connected_by'=>$owner->id,
            ]);
        }
        SocialPublishingPage::create([
            'provider'=>'linkedin-member','page_id'=>'Other_Member','name'=>'Private Other Profile',
            'access_token'=>'private-other-token','connected_by'=>User::factory()->create(['role'=>'admin'])->id,
            'verified_at'=>now(),'token_expires_at'=>now()->addHour(),
        ]);
        $route='admin.social-media.destinations';
        $first=$this->get(route($route,['per_page'=>5,'page'=>1,'lang'=>'en']))
            ->assertOk()->assertSee('Destination 01')->assertSee('Destination 05')
            ->assertDontSee('Destination 06')->assertDontSee('Private Other Profile')
            ->assertDontSee('private-page-token')->assertSee('Rows per page')->assertSee('Go to')
            ->assertSee('rel="next"',false)->assertSee('aria-disabled="true"',false);
        $p=$first->viewData('pages');
        $this->assertSame(13,$p->total());
        $this->assertSame(5,$p->perPage());
        $this->assertSame(1,$p->currentPage());
        parse_str(parse_url($p->nextPageUrl(),PHP_URL_QUERY),$params);
        $this->assertSame(['per_page'=>'5','lang'=>'en','page'=>'2'],array_intersect_key($params,array_flip(['per_page','lang','page'])));
        $second=$this->get(route($route,['per_page'=>5,'page'=>2]))
            ->assertOk()->assertSee('Destination 06')->assertSee('Destination 10')
            ->assertDontSee('Destination 01')->assertSee('rel="prev"',false);
        $this->assertSame(6,$second->viewData('pages')->firstItem());
        $last=$this->get(route($route,['per_page'=>5,'page'=>999999]))
            ->assertOk()->assertSee('Member Example')->assertDontSee('Private Other Profile')
            ->assertDontSee('Member_A7')->assertDontSee('member-token');
        $this->assertSame(3,$last->viewData('pages')->currentPage());
        $this->assertSame(13,$last->viewData('pages')->lastItem());
        $invalid=$this->get(route($route,['per_page'=>999,'page'=>-1]))->assertOk();
        $this->assertSame(10,$invalid->viewData('pages')->perPage());
        $this->assertSame(1,$invalid->viewData('pages')->currentPage());
        $composer=$this->get(route('admin.social-media.create'))->assertOk();
        $this->assertCount(13,$composer->viewData('pages'));
        $this->assertTrue($composer->viewData('pages')->contains('id',$member->id));
        Http::assertNothingSent();
    }

    public function test_destination_table_empty_state_is_safe(): void
    {
        $this->admin();
        $response=$this->get(route('admin.social-media.destinations',['page'=>200,'per_page'=>5]))
            ->assertOk()->assertSee('No Pages connected')->assertSee('Showing 0–0 of 0 destinations');
        $this->assertSame(1,$response->viewData('pages')->currentPage());
        $this->assertSame(0,$response->viewData('pages')->total());
    }

    private function enableMemberImages(): void
    {
        config()->set('filesystems.managed','local');
        Storage::fake('local');
        config()->set('social-publishing.enabled',true);
        config()->set('social-publishing.linkedin_member_enabled',true);
        config()->set('social-publishing.linkedin_member_images_enabled',true);
        Http::preventStrayRequests();
    }

    private function imageRegistration(string $url): array
    {
        return ['value'=>[
            'asset'=>'urn:li:digitalmediaAsset:Asset_123',
            'uploadMechanism'=>['com.linkedin.digitalmedia.uploading.MediaUploadHttpRequest'=>[
                'uploadUrl'=>$url,'headers'=>['media-type-family'=>'STILLIMAGE'],
            ]],
        ]];
    }

    public function test_member_image_uses_private_snapshot_and_confirms_single_publication(): void
    {
        $owner=$this->admin();
        $member=$this->member($owner);
        $this->enableMemberImages();
        $url='https://api.linkedin.com/mediaUpload/Asset_123/feedshare-uploadedImage/0?sync=1';
        Http::fake([
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7','name'=>'Member Example']),
            'https://api.linkedin.com/v2/assets?action=registerUpload'=>Http::response($this->imageRegistration($url)),
            $url=>Http::response('',201),
            'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201,['X-Restli-Id'=>'urn:li:share:456']),
        ]);
        $this->post(route('admin.social-media.posts.store'),[
            'page_ids'=>[$member->id],'body'=>'Learning with an image https://learncambodia.com',
            'photos'=>[UploadedFile::fake()->image('cover.png',40,30)],
        ])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $this->assertCount(1,$post->photos);
        $bytes=app(SocialPostPhotos::class)->bytes($post->photos[0]);
        Http::assertNothingSent();
        $publish=route('admin.social-media.posts.publish',$post);
        $payload=['confirm'=>'1','revision'=>$post->revision()];
        $this->post($publish,$payload)->assertRedirect();
        $this->assertSame('published',$post->fresh()->status);
        $this->assertSame('urn:li:share:456',$post->fresh()->remote_id);
        $this->post($publish,$payload)->assertStatus(409);
        Http::assertSentCount(4);
        Http::assertSent(fn(Request $r)=>str_contains($r->url(),'/v2/assets?')
            && $r['registerUploadRequest']['owner']==='urn:li:person:Member_A7'
            && $r['registerUploadRequest']['supportedUploadMechanism']===['SYNCHRONOUS_UPLOAD']);
        Http::assertSent(fn(Request $r)=>$r->url()===$url && $r->method()==='PUT'
            && $r->hasHeader('Authorization','Bearer member-token') && $r->body()===$bytes);
        Http::assertSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/v2/ugcPosts'
            && $r['author']==='urn:li:person:Member_A7'
            && $r['specificContent']['com.linkedin.ugc.ShareContent']['shareMediaCategory']==='IMAGE'
            && $r['specificContent']['com.linkedin.ugc.ShareContent']['media']===[['status'=>'READY','media'=>'urn:li:digitalmediaAsset:Asset_123']]);
    }


    public function test_observed_member_synchronous_upload_path_preserves_url_and_publishes_once(): void
    {
        $owner=$this->admin();
        $this->enableMemberImages();
        $photos=app(SocialPostPhotos::class)->snapshot([UploadedFile::fake()->image('cover.png')],[],$owner);
        $bytes=app(SocialPostPhotos::class)->bytes($photos[0]);
        // Synthetic opaque segments and query; no real signed URL or token.
        $url='https://www.linkedin.com/dms-uploads/sp/sync/opaqueA/Asset_123/uploaded-image/opaqueB/0?sync=1&ut=test-signature';
        Http::fake([
            'https://api.linkedin.com/v2/assets?action=registerUpload'=>Http::response($this->imageRegistration($url)),
            $url=>Http::response('',201),
            'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201,['X-Restli-Id'=>'urn:li:share:789']),
        ]);
        $service=app(LinkedInMemberPublishing::class);
        $this->assertSame(['published','urn:li:share:789'],$service->publish('Member_A7','member-token','Image',$photos,null));
        $this->assertNull($service->failureDetails());
        Http::assertSentCount(3);
        Http::assertSent(fn(Request $r)=>$r->url()===$url && $r->method()==='PUT'
            && $r->hasHeader('Authorization','Bearer member-token')
            && $r->hasHeader('media-type-family','STILLIMAGE') && $r->body()===$bytes);
        Http::assertSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/v2/ugcPosts'
            && $r['specificContent']['com.linkedin.ugc.ShareContent']['media']===[['status'=>'READY','media'=>'urn:li:digitalmediaAsset:Asset_123']]);
    }

    public function test_member_images_reject_extra_photos_videos_and_disabled_feature(): void
    {
        $member=$this->member($this->admin());
        $this->enableMemberImages();
        Http::fake();
        $payload=['page_ids'=>[$member->id],'body'=>'Image post'];
        $this->post(route('admin.social-media.posts.store'),$payload+[
            'photos'=>[UploadedFile::fake()->image('one.png'),UploadedFile::fake()->image('two.png')],
        ])->assertSessionHasErrors('body');
        $this->post(route('admin.social-media.posts.store'),$payload+['video_media_id'=>1])->assertSessionHasErrors('body');
        config()->set('social-publishing.linkedin_member_images_enabled',false);
        $this->post(route('admin.social-media.posts.store'),$payload+[
            'photos'=>[UploadedFile::fake()->image('one.png')],
        ])->assertSessionHasErrors('body');
        $this->assertDatabaseCount('social_publishing_posts',0);
        Http::assertNothingSent();
    }

    public function test_member_image_upload_rejects_untrusted_urls_and_async_registration_without_posting(): void
    {
        $owner=$this->admin();
        $this->enableMemberImages();
        $photos=app(SocialPostPhotos::class)->snapshot([UploadedFile::fake()->image('cover.png')],[],$owner);
        $url='';
        Http::fake(function (Request $r) use (&$url) {
            $this->assertSame('https://api.linkedin.com/v2/assets?action=registerUpload',$r->url());
            return Http::response($this->imageRegistration($url));
        });
        foreach ([
            'https://evil.example/mediaUpload/Asset_123/feedshare-uploadedImage/0?sync=1',
            'https://api.linkedin.com/mediaUpload/Other_Asset/feedshare-uploadedImage/0?sync=1',
            'https://api.linkedin.com/mediaUpload/Asset_123/feedshare-uploadedImage/0?sync=0',
            'https://www.linkedin.com:444/dms-uploads/Asset_123/feedshare-uploadedImage/0?sync=1',
            'https://www.linkedin.com/dms-uploads/sp/sync/opaqueA/Other_Asset/uploaded-image/opaqueB/0?sync=1',
            'https://www.linkedin.com/dms-uploads/sp/async/opaqueA/Asset_123/uploaded-image/opaqueB/0?sync=1',
            'https://www.linkedin.com/dms-uploads/sp/sync/opaqueA/Asset_123/uploaded-image/opaqueB/0?sync=0',
            'https://www.linkedin.com/dms-uploads/sp/sync/opaqueA/Asset_123/uploaded-image/%2F/0?sync=1',
            'https://www.linkedin.com.evil.example/dms-uploads/sp/sync/opaqueA/Asset_123/uploaded-image/opaqueB/0?sync=1',
        ] as $url) {
            $this->assertSame(['rejected',null],app(LinkedInMemberPublishing::class)->publish('Member_A7','member-token','Image',$photos,null));
        }
        Http::assertSentCount(9);
    }

    public function test_member_image_upload_failure_never_creates_text_fallback_and_missing_receipt_is_uncertain(): void
    {
        $owner=$this->admin();
        $this->enableMemberImages();
        $photos=app(SocialPostPhotos::class)->snapshot([UploadedFile::fake()->image('cover.png')],[],$owner);
        $url='https://www.linkedin.com/dms-uploads/Asset_123/feedshare-uploadedImage/0?sync=1';
        $uploadStatus=403;
        Http::fake(function (Request $r) use ($url,&$uploadStatus) {
            return match ($r->url()) {
                'https://api.linkedin.com/v2/assets?action=registerUpload'=>Http::response($this->imageRegistration($url)),
                $url=>Http::response('',$uploadStatus),
                'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201),
                default=>throw new \RuntimeException('Unexpected provider request.'),
            };
        });
        $service=app(LinkedInMemberPublishing::class);
        $provider=app(\App\Support\PagePublishing::class);
        $this->assertSame(['rejected',null],$provider->publish('linkedin-member','Member_A7','member-token','Image',$photos,null));
        $this->assertSame(['stage'=>'photo_upload','message'=>'LinkedIn did not confirm binary image upload.','http_status'=>403],$provider->failureDetails());
        Http::assertSentCount(2);
        $uploadStatus=201;
        $this->assertSame(['uncertain',null],$service->publish('Member_A7','member-token','Image',$photos,null));
        Http::assertSentCount(5);
        Storage::disk('local')->put($photos[0]['path'],'changed bytes');
        $this->assertSame(['rejected',null],$service->publish('Member_A7','member-token','Image',$photos,null));
        Http::assertSentCount(5);
    }
}
