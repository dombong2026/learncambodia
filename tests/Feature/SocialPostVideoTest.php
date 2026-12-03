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
}
