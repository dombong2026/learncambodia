<?php

namespace Tests\Feature;

use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use App\Models\EditorMedia;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class SocialPublishingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin']))->withSession(['auth.password_confirmed_at'=>time()]);
    }

    public function test_page_manager_is_restricted_and_personal_destinations_are_refused(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['role'=>'student']))->get(route('admin.social-media.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role'=>'admin','admin_permissions'=>['media']]))->get(route('admin.social-media.index'))->assertForbidden();
        $this->admin();
        $this->get(route('admin.social-media.index'))->assertOk()->assertSee('Social Media Manager');
        $this->post(route('admin.social-media.pages.store'),['provider'=>'linkedin','page_id'=>'urn:li:person:abc','password'=>'test-token'])->assertSessionHasErrors('connection');
        Http::fake(['https://graph.facebook.com/*'=>Http::response(['id'=>'123','name'=>'Personal user'],200)]);
        $this->post(route('admin.social-media.pages.store'),['provider'=>'facebook','page_id'=>'123','password'=>'test-token'])->assertSessionHasErrors('connection');
        $this->assertDatabaseCount('social_publishing_pages',0);
    }

    public function test_connection_diagnostics_are_actionable_and_do_not_expose_provider_secrets(): void
    {
        $this->admin();
        Http::preventStrayRequests();
        $cases = [
            [401, 'Access token rejected'],
            [403, 'Provider access denied'],
            [426, 'Provider API version is not supported'],
            [429, 'Provider rate limit reached'],
            [503, 'Provider service is temporarily unavailable'],
        ];
        $sequence = Http::sequence();
        foreach ($cases as [$status, $message]) {
            $sequence->push(['message'=>'provider-private-secret'], $status);
        }
        $sequence->push(['elements'=>[]]);
        Http::fake(['https://api.linkedin.com/rest/organizationAcls*'=>$sequence]);
        foreach ($cases as [$status, $message]) {
            $this->post(route('admin.social-media.pages.store'), ['provider'=>'linkedin','page_id'=>'789','password'=>'private-test-token'])
                ->assertRedirect(route('admin.social-media.connect'))->assertSessionHasErrors('connection');
            $error = session('errors')->first('connection');
            $this->assertStringContainsString($message, $error);
            $this->assertStringNotContainsString('provider-private-secret', $error);
            $this->assertStringNotContainsString('private-test-token', $error);
        }
        $this->post(route('admin.social-media.pages.store'), ['provider'=>'linkedin','page_id'=>'789','password'=>'private-test-token'])
            ->assertSessionHasErrors('connection');
        $this->assertStringContainsString('Organization administrator access was not verified', session('errors')->first('connection'));
        $this->assertDatabaseCount('social_publishing_pages', 0);
        $this->assertDatabaseCount('social_publishing_posts', 0);
        Http::assertSentCount(6);
    }

    public function test_facebook_draft_requires_explicit_confirmation_and_cannot_be_republished(): void
    {
        $this->admin();
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/*/me*'=>Http::response(['id'=>'123','name'=>'Example Page','category'=>'Education'],200),
            'https://graph.facebook.com/*/123/feed'=>Http::response(['id'=>'123_456'],200),
        ]);
        $this->post(route('admin.social-media.pages.store'),['provider'=>'facebook','page_id'=>'123','password'=>'secret-page-token'])->assertSessionHas('status','Page connection verified.');
        $page=SocialPublishingPage::sole();
        $this->assertNotSame('secret-page-token',DB::table('social_publishing_pages')->value('access_token'));
        $this->assertArrayNotHasKey('access_token',$page->toArray());
        $this->get(route('admin.social-media.index'))->assertDontSee('secret-page-token');
        $this->post(route('admin.social-media.posts.store'),['page_id'=>$page->id,'body'=>'LearnCambodia update'])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $url=route('admin.social-media.posts.publish',$post);
        $data=['confirm'=>'1','revision'=>hash('sha256',$post->body)];
        $this->post($url,$data)->assertForbidden();
        config()->set('social-publishing.enabled',true);
        $this->post($url,['revision'=>$data['revision']])->assertSessionHasErrors('confirm');
        $this->post($url,['confirm'=>'1','revision'=>str_repeat('0',64)])->assertStatus(409);
        $this->post($url,$data)->assertRedirect();
        $this->assertSame('published',$post->fresh()->status);
        $this->assertSame('123_456',$post->fresh()->remote_id);
        $this->post($url,$data)->assertStatus(409);
        Http::assertSentCount(3);
        Http::assertSent(fn(Request $r)=>$r->method()==='POST'&&str_ends_with($r->url(),'/123/feed')&&$r['message']==='LearnCambodia update');
    }

    public function test_linkedin_posts_use_only_organization_author_and_unknown_outcome_is_not_retried(): void
    {
        $this->admin();
        config()->set('social-publishing.enabled',true);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.linkedin.com/rest/organizationAcls*'=>Http::response(['elements'=>[['organizationTarget'=>'urn:li:organization:789','role'=>'ADMINISTRATOR','state'=>'APPROVED']]],200),
            'https://api.linkedin.com/rest/organizations/789'=>Http::response(['id'=>789,'localizedName'=>'Example Company'],200),
            'https://api.linkedin.com/rest/posts'=>Http::response([],503),
        ]);
        $this->post(route('admin.social-media.pages.store'),['provider'=>'linkedin','page_id'=>'789','password'=>'secret-org-token'])->assertRedirect();
        $page=SocialPublishingPage::sole();
        $this->post(route('admin.social-media.posts.store'),['page_id'=>$page->id,'body'=>'Organization news'])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $url=route('admin.social-media.posts.publish',$post);
        $data=['confirm'=>'1','revision'=>hash('sha256',$post->body)];
        $this->post($url,$data)->assertRedirect();
        $this->assertSame('uncertain',$post->fresh()->status);
        Http::assertSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/rest/posts'&&$r['author']==='urn:li:organization:789');
        $this->post($url,$data)->assertStatus(409);
        Http::assertSentCount(5);
        $this->delete(route('admin.social-media.pages.disconnect',$page))->assertRedirect();
        $this->assertNull($page->fresh()->access_token);
        $this->assertDatabaseCount('social_publishing_posts',1);
    }

    public function test_multi_page_photo_drafts_are_private_and_snapshot_media_library_content(): void
    {
        $this->admin();
        config()->set('filesystems.managed','local');
        Storage::fake('local');
        Http::preventStrayRequests();
        $facebook = SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Facebook Page','access_token'=>'test','verified_at'=>now()]);
        $linkedin = SocialPublishingPage::create(['provider'=>'linkedin','page_id'=>'789','name'=>'LinkedIn Page','access_token'=>'test','verified_at'=>now()]);
        $photo = UploadedFile::fake()->image('source.png',100,100);
        $contents = file_get_contents($photo->getRealPath());
        Storage::disk('local')->put('editor-media/source.png',$contents);
        $media=EditorMedia::create(['uploaded_by'=>auth()->id(),'context'=>'library','path'=>'editor-media/source.png','mime'=>'image/png','original_name'=>'source.png','size'=>strlen($contents)]);
        $this->post(route('admin.social-media.posts.store'),['page_ids'=>[$facebook->id,$linkedin->id],'body'=>'Shared update','media_ids'=>[$media->id],'photos'=>[UploadedFile::fake()->image('second.jpg',100,100)]])->assertRedirect(route('admin.social-media.index',['status'=>'draft']));
        $posts=SocialPublishingPost::orderBy('id')->get();
        $this->assertCount(2,$posts);
        $this->assertCount(2,$posts[0]->photos);
        $this->assertSame($posts[0]->photos,$posts[1]->photos);
        $this->assertSame('draft',$posts[0]->status);
        Storage::disk('local')->delete('editor-media/source.png');
        $url=route('admin.social-media.posts.photo',[$posts[0],0]);
        $this->get($url)->assertOk()->assertHeader('Content-Type','image/jpeg');
        $this->get(route('admin.social-media.posts.photo',[$posts[0],1]))->assertOk()->assertHeader('Content-Type','image/png');
        $this->actingAs(User::factory()->create(['role'=>'student']))->get($url)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_scheduled_posts_are_explicitly_confirmed_cancelled_and_sent_once_when_due(): void
    {
        $this->admin();
        config()->set('social-publishing.enabled',true);
        config()->set('social-publishing.scheduler_enabled',true);
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/*/me*'=>Http::response(['id'=>'123','name'=>'Example Page','category'=>'Education'],200),
            'https://graph.facebook.com/*/123/feed'=>Http::response(['id'=>'123_456'],200),
        ]);
        $page=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Example Page','access_token'=>'test','verified_at'=>now()]);
        $this->post(route('admin.social-media.posts.store'),['page_id'=>$page->id,'body'=>'Cancel me'])->assertRedirect();
        $this->post(route('admin.social-media.posts.store'),['page_id'=>$page->id,'body'=>'Send later'])->assertRedirect();
        $posts=SocialPublishingPost::orderBy('id')->get();
        $time=now()->addMinutes(10)->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i');
        foreach ($posts as $post) {
            $this->post(route('admin.social-media.posts.publish',$post),['confirm'=>'1','revision'=>$post->revision(),'scheduled_at'=>$time])->assertRedirect();
            $this->assertSame('scheduled',$post->fresh()->status);
        }
        $this->delete(route('admin.social-media.pages.disconnect',$page))->assertRedirect();
        // Reconnect locally to exercise cancellation and due processing without live OAuth.
        $this->assertFalse($page->fresh()->connected());
        $page->refresh()->update(['access_token'=>'test','verified_at'=>now()]);
        $this->assertTrue($page->fresh()->connected());
        $this->post(route('admin.social-media.posts.cancel',$posts[0]))->assertRedirect();
        $this->assertSame('cancelled',$posts[0]->fresh()->status);
        $this->artisan('social-media:publish-due')->assertExitCode(0);
        Http::assertNothingSent();
        $this->travel(11)->minutes();
        $this->artisan('social-media:publish-due')->assertExitCode(0);
        $this->artisan('social-media:publish-due')->assertExitCode(0);
        $this->assertSame('published',$posts[1]->fresh()->status);
        $this->assertSame('cancelled',$posts[0]->fresh()->status);
        Http::assertSentCount(2);
        $this->travelBack();
    }

    public function test_facebook_photo_post_uses_unpublished_upload_before_page_feed(): void
    {
        $this->admin();
        config()->set('filesystems.managed','local');
        config()->set('social-publishing.enabled',true);
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/*/me*'=>Http::response(['id'=>'123','name'=>'Example Page','category'=>'Education'],200),
            'https://graph.facebook.com/*/123/photos'=>Http::response(['id'=>'654'],200),
            'https://graph.facebook.com/*/123/feed'=>Http::response(['id'=>'123_456'],200),
        ]);
        $page=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Example Page','access_token'=>'test','verified_at'=>now()]);
        $this->post(route('admin.social-media.posts.store'),['page_id'=>$page->id,'body'=>'Photo update','photos'=>[UploadedFile::fake()->image('sample.png',100,100)]])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $this->post(route('admin.social-media.posts.publish',$post),['confirm'=>'1','revision'=>$post->revision()])->assertRedirect();
        $this->assertSame('published',$post->fresh()->status);
        Http::assertSentCount(3);
        Http::assertSent(fn(Request $r)=>str_ends_with($r->url(),'/123/feed') && str_contains(urldecode($r->body()),'attached_media[0]'));
    }

    public function test_photo_upload_rejection_reports_safe_stage_and_never_creates_feed_post(): void
    {
        $this->admin();
        config()->set('filesystems.managed','local');
        config()->set('social-publishing.enabled',true);
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/*/me*'=>Http::response(['id'=>'123','name'=>'Example Page','category'=>'Education'],200),
            'https://graph.facebook.com/*/123/photos'=>Http::response(['error'=>['code'=>190,'error_subcode'=>463,'message'=>'private-provider-response']],400),
        ]);
        $page=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Example Page','access_token'=>'private-token','verified_at'=>now()]);
        $this->post(route('admin.social-media.posts.store'),['page_id'=>$page->id,'body'=>'Photo update','photos'=>[UploadedFile::fake()->image('sample.png',100,100)]])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $this->post(route('admin.social-media.posts.publish',$post),['confirm'=>'1','revision'=>$post->revision()])->assertRedirect()->assertSessionHasErrors('publication');
        $message=session('errors')->first('publication');
        $this->assertStringContainsString('Photo upload: Access token rejected',$message);
        $this->assertStringNotContainsString('private-provider-response',$message);
        $this->assertStringNotContainsString('private-token',$message);
        $this->assertSame('rejected',$post->fresh()->status);
        Http::assertSentCount(2);
        $this->post(route('admin.social-media.posts.publish',$post),['confirm'=>'1','revision'=>$post->revision()])->assertStatus(409);
        Http::assertSentCount(2);
    }

    public function test_feed_rejection_reports_permissions_without_repeating_provider_write(): void
    {
        $this->admin();
        config()->set('social-publishing.enabled',true);
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/*/me*'=>Http::response(['id'=>'123','name'=>'Example Page','category'=>'Education'],200),
            'https://graph.facebook.com/*/123/feed'=>Http::response(['error'=>['code'=>200,'message'=>'private-provider-response']],403),
        ]);
        $page=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Example Page','access_token'=>'private-token','verified_at'=>now()]);
        $this->post(route('admin.social-media.posts.store'),['page_id'=>$page->id,'body'=>'Text update'])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $this->post(route('admin.social-media.posts.publish',$post),['confirm'=>'1','revision'=>$post->revision()])->assertRedirect()->assertSessionHasErrors('publication');
        $this->assertStringContainsString('Feed publication: Provider access denied',session('errors')->first('publication'));
        $this->assertSame('rejected',$post->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_reconnect_is_available_for_saved_page_and_preserves_failed_connection(): void
    {
        $this->admin();
        config()->set('social-page-oauth.enabled',false);
        Http::preventStrayRequests();
        Http::fake(['https://graph.facebook.com/*/me*'=>Http::response([
            'error'=>['code'=>100,'error_subcode'=>33,'message'=>'provider-private-secret'],
        ],400)]);
        $page=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Example Page','access_token'=>'old-private-token','verified_at'=>now()]);
        $this->get(route('admin.social-media.destinations'))->assertOk()
            ->assertSee('Reconnect')->assertSee('remote access not currently checked')->assertDontSee('old-private-token');
        $this->get(route('admin.social-media.connect',['provider'=>'facebook','page_id'=>'123']))->assertOk()
            ->assertSee('Reconnect a Page')->assertSee('value="123"',false)->assertSee('Facebook native authorization requires');
        $this->post(route('admin.social-media.pages.store'),['provider'=>'facebook','page_id'=>'123','password'=>'new-private-token'])
            ->assertRedirect(route('admin.social-media.connect'))->assertSessionHasErrors('connection');
        $message=session('errors')->first('connection');
        $this->assertStringContainsString('HTTP 400, provider code 100, subcode 33',$message);
        $this->assertStringNotContainsString('provider-private-secret',$message);
        $this->assertStringNotContainsString('new-private-token',$message);
        $this->assertSame('old-private-token',$page->fresh()->access_token);
        Http::assertSentCount(1);
    }
}
