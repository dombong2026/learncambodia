<?php

namespace Tests\Feature;

use App\Models\EditorMedia;
use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use App\Support\PagePublishing;
use App\Support\SocialPostVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SocialPostVideoTest extends TestCase
{
    use RefreshDatabase;

    private function adminVideo(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin']))->withSession(['auth.password_confirmed_at'=>time()]);
        config()->set('filesystems.managed','local');
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    private function sampleMp4(): string
    {
        // Container signature fixture, not a playable video.
        return pack('N',24).'ftypisom'.pack('N',512).'isommp42'.pack('N',8).'free';
    }

    private function savedVideo(): array
    {
        $bytes=$this->sampleMp4();
        $path='editor-media/social-publishing/12345678-1234-1234-1234-123456789abc.mp4';
        Storage::disk('local')->put($path,$bytes);
        return ['path'=>$path,'mime'=>'video/mp4','sha256'=>hash('sha256',$bytes),'size'=>strlen($bytes)];
    }

    public function test_video_library_snapshot_is_private_and_cannot_mix_with_photos(): void
    {
        $this->adminVideo();
        $bytes=$this->sampleMp4();
        $this->assertSame('video/mp4',(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes));
        $page=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Page','access_token'=>'test','verified_at'=>now()]);
        Storage::disk('local')->put('editor-media/clip.mp4',$bytes);
        $media=EditorMedia::create(['uploaded_by'=>auth()->id(),'context'=>'library','path'=>'editor-media/clip.mp4','mime'=>'video/mp4','original_name'=>'clip.mp4','size'=>strlen($bytes)]);
        $data=['page_id'=>$page->id,'body'=>'Video update','video_media_id'=>$media->id];
        $this->post(route('admin.social-media.posts.store'),$data+['photos'=>[UploadedFile::fake()->image('photo.png')]])->assertSessionHasErrors('video');
        $this->assertDatabaseCount('social_publishing_posts',0);
        $this->post(route('admin.social-media.posts.store'),$data)->assertRedirect();
        $post=SocialPublishingPost::sole();
        $this->assertNotNull($post->video);
        $this->assertNotSame(hash('sha256',$post->body),$post->revision());
        Storage::disk('local')->delete('editor-media/clip.mp4');
        $this->assertSame($bytes,app(SocialPostVideo::class)->bytes($post->video));
        $url=route('admin.social-media.posts.video',$post);
        $this->get($url)->assertOk()->assertHeader('Content-Type','video/mp4');
        $this->actingAs(User::factory()->create(['role'=>'student']))->get($url)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_facebook_video_delivery_checks_receipt_without_repeating_publication(): void
    {
        $this->adminVideo();
        config()->set('social-publishing.enabled',true);
        $video=$this->savedVideo();
        Http::fake([
            'https://graph-video.facebook.com/*/123/videos'=>Http::response(['id'=>'456']),
            'https://graph.facebook.com/*/456*'=>Http::response(['id'=>'456','published'=>true,'status'=>['video_status'=>'processing']]),
        ]);
        $this->assertSame(['uncertain','456'],app(PagePublishing::class)->publish('facebook','123','test','Update',[],$video));
        Http::assertSentCount(2);
        Http::assertSent(fn(Request $r)=>$r->method()==='POST'&&str_ends_with($r->url(),'/123/videos'));
    }

    public function test_linkedin_video_parts_are_uploaded_then_organization_post_is_created(): void
    {
        $this->adminVideo();
        config()->set('social-publishing.enabled',true);
        $video=$this->savedVideo(); $size=$video['size'];
        $url='https://www.linkedin.com/dms-uploads/test/uploadedVideo?signature=example';
        Http::fake([
            'https://api.linkedin.com/rest/videos?action=initializeUpload'=>Http::response(['value'=>['video'=>'urn:li:video:abc','uploadToken'=>'','uploadInstructions'=>[['firstByte'=>0,'lastByte'=>$size-1,'uploadUrl'=>$url]]]]),
            $url=>Http::response('',200,['ETag'=>'"part-1"']),
            'https://api.linkedin.com/rest/videos?action=finalizeUpload'=>Http::response([],200),
            'https://api.linkedin.com/rest/videos/urn%3Ali%3Avideo%3Aabc'=>Http::response(['owner'=>'urn:li:organization:789','status'=>'AVAILABLE']),
            'https://api.linkedin.com/rest/posts'=>Http::response('',201,['x-restli-id'=>'urn:li:share:456']),
        ]);
        $this->assertSame(['published','urn:li:share:456'],app(PagePublishing::class)->publish('linkedin','789','test','Update',[],$video));
        Http::assertSentCount(5);
        Http::assertSent(fn(Request $r)=>$r->url()===$url && $r->method()==='PUT' && !$r->hasHeader('Authorization') && $r->body()===$this->sampleMp4());
        Http::assertSent(fn(Request $r)=>str_contains($r->url(),'finalizeUpload') && $r['finalizeUploadRequest']['uploadedPartIds']===['part-1']);
        Http::assertSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/rest/posts' && $r['author']==='urn:li:organization:789' && $r['content']['media']['id']==='urn:li:video:abc');
    }

    public function test_finalized_linkedin_video_can_wait_without_creating_public_post(): void
    {
        $this->adminVideo();
        config()->set('social-publishing.enabled',true);
        $video=$this->savedVideo(); $size=$video['size'];
        $url='https://www.linkedin.com/dms-uploads/test/uploadedVideo?signature=example';
        Http::fake([
            'https://api.linkedin.com/rest/videos?action=initializeUpload'=>Http::response(['value'=>['video'=>'urn:li:video:abc','uploadToken'=>'','uploadInstructions'=>[['firstByte'=>0,'lastByte'=>$size-1,'uploadUrl'=>$url]]]]),
            $url=>Http::response('',200,['ETag'=>'"part-1"']),
            'https://api.linkedin.com/rest/videos?action=finalizeUpload'=>Http::response([],200),
            'https://api.linkedin.com/rest/videos/urn%3Ali%3Avideo%3Aabc'=>Http::response(['owner'=>'urn:li:organization:789','status'=>'PROCESSING']),
        ]);
        $this->assertSame(['processing','urn:li:video:abc'],app(PagePublishing::class)->publish('linkedin','789','test','Update',[],$video));
        Http::assertSentCount(4);
        Http::assertNotSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/rest/posts');
    }

    public function test_invalid_upload_host_never_receives_video_or_token(): void
    {
        $this->adminVideo();
        config()->set('social-publishing.enabled',true);
        $video=$this->savedVideo();
        Http::fake(['https://api.linkedin.com/rest/videos?action=initializeUpload'=>Http::response(['value'=>[
            'video'=>'urn:li:video:abc','uploadToken'=>'','uploadInstructions'=>[['firstByte'=>0,'lastByte'=>$video['size']-1,'uploadUrl'=>'https://example.invalid/dms-uploads/evil']],
        ]])]);
        $this->assertSame(['rejected',null],app(PagePublishing::class)->publish('linkedin','789','test','Update',[],$video));
        Http::assertSentCount(1);
    }

    private function memberVideo(): SocialPublishingPage
    {
        $this->adminVideo();
        config()->set('social-publishing.enabled',true);
        config()->set('social-publishing.scheduler_enabled',true);
        config()->set('social-publishing.linkedin_member_enabled',true);
        config()->set('social-publishing.linkedin_member_images_enabled',true);
        config()->set('social-publishing.linkedin_member_video_enabled',true);
        return SocialPublishingPage::create(['provider'=>'linkedin-member','page_id'=>'Member_A7','name'=>'Member',
            'access_token'=>'member-token','verified_at'=>now(),'connected_by'=>auth()->id(),'token_expires_at'=>now()->addHour()]);
    }

    public function test_member_video_library_and_direct_upload_share_existing_draft_pipeline(): void
    {
        $member=$this->memberVideo();
        Http::fake();
        $bytes=$this->sampleMp4();
        Storage::disk('local')->put('editor-media/member.mp4',$bytes);
        $media=EditorMedia::create(['uploaded_by'=>auth()->id(),'context'=>'library','path'=>'editor-media/member.mp4','mime'=>'video/mp4','original_name'=>'member.mp4','size'=>strlen($bytes)]);
        $facebook=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Page','access_token'=>'test','verified_at'=>now()]);
        $payload=['page_ids'=>[$member->id,$facebook->id],'body'=>'Mixed video','video_media_id'=>$media->id];
        $this->get(route('admin.social-media.create'))->assertOk()->assertSee('data-member-video="1"',false);
        $this->post(route('admin.social-media.posts.store'),$payload+['photos'=>[UploadedFile::fake()->image('photo.png')]])->assertSessionHasErrors('video');
        $this->post(route('admin.social-media.posts.store'),$payload)->assertRedirect();
        $posts=SocialPublishingPost::orderBy('id')->get();
        $this->assertCount(2,$posts);
        $this->assertSame($posts[0]->video,$posts[1]->video);
        $this->assertSame($bytes,app(SocialPostVideo::class)->bytes($posts[0]->video));
        // Use a real temporary file and content-derived MIME detection rather than
        // the fake file's extension-derived MIME mapping (which may report application/mp4).
        $path=tempnam(sys_get_temp_dir(),'member-video-');
        $this->assertIsString($path);
        try {
            $this->assertSame(strlen($bytes),file_put_contents($path,$bytes));
            $upload=new UploadedFile($path,'member.mp4','video/mp4',UPLOAD_ERR_OK,true);
            $this->assertSame('video/mp4',$upload->getMimeType());
            $response=$this->post(route('admin.social-media.posts.store'),['page_ids'=>[$member->id],'body'=>'Direct video','video'=>$upload]);
            $response->assertSessionHasNoErrors();
            $direct=SocialPublishingPost::where('body','Direct video')->sole();
            $response->assertRedirect(route('admin.social-media.posts.review',$direct));
            $this->assertSame($member->id,$direct->social_publishing_page_id);
            $this->assertSame('draft',$direct->status);
            $this->assertSame($bytes,app(SocialPostVideo::class)->bytes($direct->video));
            $this->assertNotSame($posts[0]->video['path'],$direct->video['path']);
            $this->assertDatabaseCount('social_publishing_posts',3);
        } finally {
            unlink($path);
        }
        config()->set('social-publishing.linkedin_member_video_enabled',false);
        $this->post(route('admin.social-media.posts.store'),$payload)->assertSessionHasErrors('body');
        $this->assertDatabaseCount('social_publishing_posts',3);
        Http::assertNothingSent();
    }

    public function test_member_video_finalizes_then_scheduler_checks_owner_and_posts_once(): void
    {
        $member=$this->memberVideo();
        $video=$this->savedVideo();
        $bytes=$this->sampleMp4();
        $url1='https://www.linkedin.com/dms-uploads/abc/uploadedVideo?sau=fixture1';
        $url2='https://www.linkedin.com/dms-uploads/abc/uploadedVideo?sau=fixture2';
        $stateUrl='https://api.linkedin.com/rest/videos/urn%3Ali%3Avideo%3Aabc';
        Http::fake([
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7','name'=>'Member']),
            'https://api.linkedin.com/rest/videos?action=initializeUpload'=>Http::response(['value'=>[
                'video'=>'urn:li:video:abc','uploadToken'=>'','uploadInstructions'=>[
                    ['firstByte'=>0,'lastByte'=>9,'uploadUrl'=>$url1],
                    ['firstByte'=>10,'lastByte'=>$video['size']-1,'uploadUrl'=>$url2],
                ],
            ]]),
            $url1=>Http::response('',200,['ETag'=>'"part-1"']),
            $url2=>Http::response('',200,['ETag'=>'"part-2"']),
            'https://api.linkedin.com/rest/videos?action=finalizeUpload'=>Http::response([],200),
            $stateUrl=>Http::sequence()->push(['id'=>'urn:li:video:abc','owner'=>'urn:li:person:Member_A7','status'=>'PROCESSING'])
                ->push(['id'=>'urn:li:video:abc','owner'=>'urn:li:person:Member_A7','status'=>'AVAILABLE']),
            'https://api.linkedin.com/rest/posts'=>Http::response('',201,['x-restli-id'=>'urn:li:share:789']),
        ]);
        $post=SocialPublishingPost::create(['public_id'=>(string)\Illuminate\Support\Str::ulid(),'social_publishing_page_id'=>$member->id,
            'body'=>'Member video','video'=>$video,'created_by'=>auth()->id(),'status'=>'draft']);
        // Review the persisted JSON representation, as the actual HTTP review route does.
        $post->refresh();
        $delivery=app(\App\Support\SocialPostDelivery::class);
        $this->assertSame('processing',$delivery->deliver($post,auth()->user(),$post->revision()));
        $this->assertSame('urn:li:video:abc',$post->fresh()->video_asset_id);
        Http::assertNotSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/rest/posts');
        $this->artisan('social-media:publish-due')->assertExitCode(0);
        $this->assertSame('processing',$post->fresh()->status);
        $this->artisan('social-media:publish-due')->assertExitCode(0);
        $this->assertSame('published',$post->fresh()->status);
        $this->assertSame('urn:li:share:789',$post->fresh()->remote_id);
        $this->assertSame('skipped',$delivery->resumeVideo($post));
        Http::assertSent(fn(Request $r)=>str_contains($r->url(),'initializeUpload') && $r['initializeUploadRequest']['owner']==='urn:li:person:Member_A7');
        Http::assertSent(fn(Request $r)=>$r->url()===$url1 && !$r->hasHeader('Authorization') && $r->body()===substr($bytes,0,10));
        Http::assertSent(fn(Request $r)=>$r->url()===$url2 && !$r->hasHeader('Authorization') && $r->body()===substr($bytes,10));
        Http::assertSent(fn(Request $r)=>str_contains($r->url(),'finalizeUpload') && $r['finalizeUploadRequest']['uploadedPartIds']===['part-1','part-2']);
        Http::assertSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/rest/posts' && $r['author']==='urn:li:person:Member_A7' && $r['content']['media']['id']==='urn:li:video:abc');
        $this->assertCount(1,Http::recorded(fn(Request $r)=>$r->url()==='https://api.linkedin.com/rest/posts'));
        $this->assertCount(2,Http::recorded(fn(Request $r)=>$r->method()==='PUT'));
    }

    public function test_member_video_rejects_untrusted_partition_and_disabled_flag_without_public_write(): void
    {
        $member=$this->memberVideo();
        $video=$this->savedVideo();
        Http::fake(['https://api.linkedin.com/rest/videos?action=initializeUpload'=>Http::response(['value'=>[
            'video'=>'urn:li:video:abc','uploadToken'=>'','uploadInstructions'=>[
                ['firstByte'=>0,'lastByte'=>9,'uploadUrl'=>'https://www.linkedin.com/dms-uploads/abc/uploadedVideo?sau=ok'],
                ['firstByte'=>10,'lastByte'=>$video['size']-1,'uploadUrl'=>'https://www.linkedin.com/dms-uploads/wrong/uploadedVideo?sau=bad'],
            ],
        ]])]);
        $provider=app(PagePublishing::class);
        $this->assertSame(['rejected',null],$provider->publish('linkedin-member',$member->page_id,'member-token','Video',[],$video));
        $this->assertSame('video_upload',$provider->failureDetails()['stage']);
        Http::assertSentCount(1);
        config()->set('social-publishing.linkedin_member_video_enabled',false);
        $this->assertSame(['rejected',null],$provider->publish('linkedin-member',$member->page_id,'member-token','Video',[],$video));
        Http::assertSentCount(1);
    }

    public function test_member_video_processing_wrong_owner_and_ambiguous_receipt_never_replay(): void
    {
        $member=$this->memberVideo();
        $owner='urn:li:person:Other';
        Http::fake(function(Request $r) use (&$owner) {
            return match($r->url()) {
                'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7','name'=>'Member']),
                'https://api.linkedin.com/rest/videos/urn%3Ali%3Avideo%3Aabc'=>Http::response(['id'=>'urn:li:video:abc','owner'=>$owner,'status'=>'AVAILABLE']),
                'https://api.linkedin.com/rest/posts'=>Http::response([],201),
                default=>throw new \RuntimeException('Unexpected provider request.'),
            };
        });
        $make=fn()=>SocialPublishingPost::create(['public_id'=>(string)\Illuminate\Support\Str::ulid(),'social_publishing_page_id'=>$member->id,
            'body'=>'Member video','video'=>$this->savedVideo(),'created_by'=>auth()->id(),'published_by'=>auth()->id(),
            'status'=>'processing','attempted_at'=>now(),'video_asset_id'=>'urn:li:video:abc']);
        $delivery=app(\App\Support\SocialPostDelivery::class);
        $first=$make();
        $this->assertSame('rejected',$delivery->resumeVideo($first));
        Http::assertNotSent(fn(Request $r)=>$r->method()==='POST');
        $owner='urn:li:person:Member_A7';
        $second=$make();
        $this->assertSame('uncertain',$delivery->resumeVideo($second));
        $this->assertSame('skipped',$delivery->resumeVideo($second));
        $this->assertCount(1,Http::recorded(fn(Request $r)=>$r->method()==='POST'));
        $third=$make();
        $third->update(['published_by'=>User::factory()->create(['role'=>'admin'])->id]);
        $this->assertSame('rejected',$delivery->resumeVideo($third));
        $this->assertCount(1,Http::recorded(fn(Request $r)=>$r->method()==='POST'));
    }

    public function test_member_video_status_forbidden_and_disabled_processing_are_terminal_without_publication(): void
    {
        $member=$this->memberVideo();
        Http::fake([
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7','name'=>'Member']),
            'https://api.linkedin.com/rest/videos/urn%3Ali%3Avideo%3Aabc'=>Http::response(['message'=>'private provider detail'],403),
        ]);
        $make=fn()=>SocialPublishingPost::create(['public_id'=>(string)\Illuminate\Support\Str::ulid(),'social_publishing_page_id'=>$member->id,
            'body'=>'Member video','video'=>$this->savedVideo(),'created_by'=>auth()->id(),'published_by'=>auth()->id(),
            'status'=>'processing','attempted_at'=>now(),'video_asset_id'=>'urn:li:video:abc']);
        $post=$make();
        $delivery=app(\App\Support\SocialPostDelivery::class);
        $this->assertSame('rejected',$delivery->resumeVideo($post));
        $this->assertStringContainsString('Video processing',$delivery->failureGuidance());
        $this->assertStringNotContainsString('private provider detail',$delivery->failureGuidance());
        Http::assertSentCount(2);
        $this->assertSame('skipped',$delivery->resumeVideo($post));
        $second=$make();
        config()->set('social-publishing.linkedin_member_video_enabled',false);
        $this->assertSame('rejected',$delivery->resumeVideo($second));
        Http::assertSentCount(2);
    }

    public function test_observed_member_video_route_preserves_signed_url_and_validates_asset_binding(): void
    {
        $member=$this->memberVideo();
        $video=$this->savedVideo();
        $urn='urn:li:video:abc';
        $url='https://www.linkedin.com/dms-uploads/aB/9z/abc/uploadedVideo/Aa0123456789_-B?sau=fixture%2Bsignature&part=1';
        $legacy='https://www.linkedin.com/dms-uploads/abc/uploadedVideo?sau=legacy';
        $this->assertTrue(PagePublishing::validMemberVideoUploadUrl($url,$urn));
        $this->assertTrue(PagePublishing::validMemberVideoUploadUrl($legacy,$urn));
        foreach ([
            str_replace('https://','http://',$url),
            str_replace('www.linkedin.com','www.linkedin.com.example.invalid',$url),
            str_replace('www.linkedin.com','www.linkedin.com:443',$url),
            str_replace('www.linkedin.com','user@www.linkedin.com',$url),
            str_replace('/abc/','/wrong/',$url),
            str_replace('/abc/','/%61bc/',$url),
            str_replace('/aB/','/../',$url),
            str_replace('/9z/','/9zz/',$url),
            str_replace('/aB/','/a%42/',$url),
            str_replace('uploadedVideo','uploadedImage',$url),
            str_replace('Aa0123456789_-B','Aa0123456789_-',$url),
            str_replace('Aa0123456789_-B','Aa0123456789_-BB',$url),
            str_replace('Aa0123456789_-B','Aa0123456789_/B',$url),
            str_replace('/abc/','/abc/extra/',$url),
            strtok($url,'?'),
            $url.'#fragment',
            $url."\n",
        ] as $invalid) $this->assertFalse(PagePublishing::validMemberVideoUploadUrl($invalid,$urn));
        Http::fake([
            'https://api.linkedin.com/rest/videos?action=initializeUpload'=>Http::response(['value'=>[
                'video'=>$urn,'uploadToken'=>'','uploadInstructions'=>[
                    ['firstByte'=>0,'lastByte'=>$video['size']-1,'uploadUrl'=>$url],
                ],
            ]]),
            'https://www.linkedin.com/dms-uploads/*'=>Http::response('',200,['ETag'=>'"part-1"']),
            'https://api.linkedin.com/rest/videos?action=finalizeUpload'=>Http::response([],200),
        ]);
        $provider=app(PagePublishing::class);
        $this->assertSame(['processing',$urn],$provider->publish('linkedin-member',$member->page_id,'member-token','Video',[],$video));
        Http::assertSent(fn(Request $r)=>$r->url()===$url && $r->method()==='PUT' && !$r->hasHeader('Authorization') && $r->body()===$this->sampleMp4());
        Http::assertSentCount(3);
        Http::assertNotSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/rest/posts');
    }
}
