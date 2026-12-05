<?php

namespace Tests\Feature;

use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use App\Support\SocialPostDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SocialPublishingBatchTest extends TestCase
{
    use RefreshDatabase;

    private function publisher(): User
    {
        $user=User::factory()->create(['role'=>'admin']);
        $this->actingAs($user)->withSession(['auth.password_confirmed_at'=>time()]);
        config()->set('social-publishing.enabled',true);
        config()->set('social-publishing.scheduler_enabled',true);
        Http::preventStrayRequests();
        return $user;
    }

    private function page(string $provider,string $id): SocialPublishingPage
    {
        return SocialPublishingPage::create(['provider'=>$provider,'page_id'=>$id,'name'=>$provider.' Test Page','access_token'=>'test','verified_at'=>now()]);
    }

    public function test_batch_review_approves_exact_current_drafts_atomically_and_queues_once(): void
    {
        $user=$this->publisher();
        Http::fake();
        $facebook=$this->page('facebook','123'); $linkedin=$this->page('linkedin','789');
        $this->post(route('admin.social-media.posts.store'),['page_ids'=>[$facebook->id,$linkedin->id],'body'=>'Batch update'])->assertRedirect();
        $posts=SocialPublishingPost::orderBy('id')->get();
        $this->assertCount(2,$posts);
        $batch=$posts[0]->batch_id;
        $this->assertNotNull($batch);
        $this->assertSame($batch,$posts[1]->batch_id);
        $this->get(route('admin.social-media.batches.review',$batch))->assertOk()->assertSee('facebook Test Page')->assertSee('linkedin Test Page');
        $revisions=$posts->mapWithKeys(fn($post)=>[$post->public_id=>$post->revision()])->all();
        $url=route('admin.social-media.batches.confirm',$batch);
        $this->post($url,['confirm'=>'1','revisions'=>[$posts[0]->public_id=>$posts[0]->revision()]])->assertStatus(409);
        $posts[1]->update(['body'=>'Changed']);
        $this->post($url,['confirm'=>'1','revisions'=>$revisions])->assertStatus(409);
        $this->assertSame(2,SocialPublishingPost::where('status','draft')->count());
        $revisions[$posts[1]->public_id]=$posts[1]->revision();
        $linkedin->update(['access_token'=>null,'verified_at'=>null]);
        $this->post($url,['confirm'=>'1','revisions'=>$revisions])->assertStatus(409);
        $linkedin->refresh()->update(['access_token'=>'test','verified_at'=>now()]);
        config()->set('social-publishing.scheduler_enabled',false);
        $this->post($url,['confirm'=>'1','revisions'=>$revisions])->assertForbidden();
        config()->set('social-publishing.scheduler_enabled',true);
        $this->post($url,['confirm'=>'1','revisions'=>$revisions])->assertRedirect(route('admin.social-media.index',['status'=>'scheduled']));
        $this->assertSame(2,SocialPublishingPost::where('status','scheduled')->where('published_by',$user->id)->count());
        $this->assertTrue(SocialPublishingPost::where('scheduled_at','<=',now())->count()===2);
        $this->post($url,['confirm'=>'1','revisions'=>$revisions])->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_batch_requires_explicit_confirmation(): void
    {
        $this->publisher();
        Http::fake();
        $facebook=$this->page('facebook','123'); $linkedin=$this->page('linkedin','789');
        $this->post(route('admin.social-media.posts.store'),['page_ids'=>[$facebook->id,$linkedin->id],'body'=>'Batch update'])->assertRedirect();
        $posts=SocialPublishingPost::orderBy('id')->get();
        $revisions=$posts->mapWithKeys(fn($post)=>[$post->public_id=>$post->revision()])->all();
        $this->post(route('admin.social-media.batches.confirm',$posts[0]->batch_id),['revisions'=>$revisions])->assertSessionHasErrors('confirm');
        $this->assertSame(2,SocialPublishingPost::where('status','draft')->count());
        Http::assertNothingSent();
    }

    public function test_linkedin_processing_is_resumed_without_upload_or_duplicate_public_write(): void
    {
        $user=$this->publisher();
        $page=$this->page('linkedin','789');
        $post=SocialPublishingPost::create([
            'public_id'=>(string)Str::ulid(),'social_publishing_page_id'=>$page->id,'body'=>'Video update',
            'created_by'=>$user->id,'published_by'=>$user->id,'status'=>'processing','attempted_at'=>now(),
            'video'=>['path'=>'private-test-fixture'],'video_asset_id'=>'urn:li:video:abc',
        ]);
        Http::fake([
            'https://api.linkedin.com/rest/organizationAcls*'=>Http::response(['elements'=>[['organizationTarget'=>'urn:li:organization:789','role'=>'ADMINISTRATOR','state'=>'APPROVED']]]),
            'https://api.linkedin.com/rest/organizations/789'=>Http::response(['id'=>789,'localizedName'=>'Test Page']),
            'https://api.linkedin.com/rest/videos/urn%3Ali%3Avideo%3Aabc'=>Http::sequence()->push(['owner'=>'urn:li:organization:789','status'=>'PROCESSING'])->push(['owner'=>'urn:li:organization:789','status'=>'AVAILABLE']),
            'https://api.linkedin.com/rest/posts'=>Http::response('',201,['x-restli-id'=>'urn:li:share:123']),
        ]);
        $delivery=app(SocialPostDelivery::class);
        $this->assertSame('processing',$delivery->resumeVideo($post));
        $this->assertSame('processing',$post->fresh()->status);
        $this->assertSame('published',$delivery->resumeVideo($post));
        $this->assertSame('published',$post->fresh()->status);
        $this->assertSame('urn:li:share:123',$post->fresh()->remote_id);
        $this->assertSame('skipped',$delivery->resumeVideo($post));
        $this->assertCount(1,Http::recorded(fn(Request $r)=>$r->method()==='POST'));
        Http::assertSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/rest/posts' && $r['content']['media']['id']==='urn:li:video:abc');
    }

    public function test_cancelled_and_expired_video_processing_never_publishes(): void
    {
        $user=$this->publisher();
        Http::fake();
        $page=$this->page('linkedin','789');
        $post=SocialPublishingPost::create([
            'public_id'=>(string)Str::ulid(),'social_publishing_page_id'=>$page->id,'body'=>'Video update',
            'published_by'=>$user->id,'status'=>'processing','attempted_at'=>now(),
            'video'=>['path'=>'private-test-fixture'],'video_asset_id'=>'urn:li:video:abc',
        ]);
        $this->post(route('admin.social-media.posts.cancel',$post))->assertRedirect();
        $this->assertSame('skipped',app(SocialPostDelivery::class)->resumeVideo($post));
        $this->assertSame('cancelled',$post->fresh()->status);
        $expired=SocialPublishingPost::create([
            'public_id'=>(string)Str::ulid(),'social_publishing_page_id'=>$page->id,'body'=>'Expired video update',
            'published_by'=>$user->id,'status'=>'processing','attempted_at'=>now()->subDays(2),
            'video'=>['path'=>'private-expired-fixture'],'video_asset_id'=>'urn:li:video:expired',
        ]);
        $this->assertSame('rejected',app(SocialPostDelivery::class)->resumeVideo($expired));
        $this->assertSame('rejected',$expired->fresh()->status);
        $this->assertSame('cancelled',$post->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_facebook_video_reconciliation_only_reads_known_receipt(): void
    {
        $user=$this->publisher();
        $page=$this->page('facebook','123');
        $post=SocialPublishingPost::create([
            'public_id'=>(string)Str::ulid(),'social_publishing_page_id'=>$page->id,'body'=>'Video update',
            'published_by'=>$user->id,'status'=>'uncertain','attempted_at'=>now(),
            'video'=>['path'=>'private-test-fixture'],'remote_id'=>'456',
        ]);
        Http::fake([
            'https://graph.facebook.com/*/me*'=>Http::response(['id'=>'123','name'=>'Test Page','category'=>'Education']),
            'https://graph.facebook.com/*/456*'=>Http::response(['id'=>'456','from'=>['id'=>'123'],'published'=>true,'status'=>['video_status'=>'ready']]),
        ]);
        $this->post(route('admin.social-media.posts.check-video',$post))->assertRedirect();
        $this->assertSame('published',$post->fresh()->status);
        Http::assertSentCount(2);
        $this->assertCount(0,Http::recorded(fn(Request $r)=>$r->method()!=='GET'));
    }
}
