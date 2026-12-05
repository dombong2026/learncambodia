<?php

namespace Tests\Feature;

use App\Models\ContentEntry;
use App\Models\EditorMedia;
use App\Models\SocialPublishingPage;
use App\Models\SocialPublishingPost;
use App\Models\User;
use App\Support\SocialPostPhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SocialFeaturedPhotoTest extends TestCase
{
    use RefreshDatabase;

    private function cover(User $admin,string $mime='image/png'): EditorMedia
    {
        $extension=$mime==='image/webp'?'webp':'png';
        if ($extension==='webp') {
            $image=imagecreatetruecolor(160,90);
            ob_start();imagewebp($image);$bytes=ob_get_clean();
        } else {
            $upload=UploadedFile::fake()->image('cover.png',160,90);
            $bytes=file_get_contents($upload->getRealPath());
            $this->assertIsString($bytes);
        }
        $path='editor-media/'.uniqid('cover-').'.'.$extension;
        Storage::disk('local')->put($path,$bytes);
        return EditorMedia::create(['context'=>'library','uploaded_by'=>$admin->id,'path'=>$path,'mime'=>$mime,'size'=>strlen($bytes),'original_name'=>'Cover.'.$extension]);
    }

    private function article(User $admin,EditorMedia $cover,string $title,string $status='published'): ContentEntry
    {
        return ContentEntry::create(['type'=>'post','title'=>$title,'slug'=>str($title)->slug(),'status'=>$status,'published_at'=>now(),'created_by'=>$admin->id,'body'=>'Article','featured_kind'=>'image','featured_media_id'=>$cover->id]);
    }

    public function test_public_cover_is_selected_and_snapshotted_without_media_permission_or_provider_calls(): void
    {
        config()->set('filesystems.managed','local');
        Storage::fake('local');Http::fake();
        $admin=User::factory()->create(['role'=>'admin','admin_permissions'=>['social-publishing']]);
        $this->actingAs($admin);
        $cover=$this->cover($admin);
        $article=$this->article($admin,$cover,'Featured public article');
        $page=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Test Page','access_token'=>'test','verified_at'=>now()]);
        $ref=$this->getJson(route('admin.social-media.content.search',['type'=>'article','q'=>'Featured public']))->assertOk()
            ->assertJsonPath('items.0.featured_photo.media_id',$cover->id)
            ->assertJsonMissingPath('items.0.featured_photo.path')->json('items.0.featured_photo.ref');
        $payload=['page_ids'=>[$page->id],'body'=>'Public promotion','featured_refs'=>[$ref]];
        $this->post(route('admin.social-media.posts.store'),$payload)->assertRedirect();
        $post=SocialPublishingPost::sole();
        $this->assertSame('draft',$post->status);
        $this->assertCount(1,$post->photos);
        $this->assertSame(Storage::disk('local')->get($cover->path),app(SocialPostPhotos::class)->bytes($post->photos[0]));
        $article->update(['status'=>'draft']);
        $this->post(route('admin.social-media.posts.store'),$payload)->assertSessionHasErrors('featured_refs');
        $this->assertDatabaseCount('social_publishing_posts',1);
        Http::assertNothingSent();
    }

    public function test_webp_conversion_preserves_original_and_rejects_duplicates_and_video_conflicts(): void
    {
        config()->set('filesystems.managed','local');Storage::fake('local');Http::fake();
        $admin=User::factory()->create(['role'=>'admin']);$this->actingAs($admin);
        $cover=$this->cover($admin,'image/webp');$original=Storage::disk('local')->get($cover->path);
        $article=$this->article($admin,$cover,'Featured WebP article');
        $other=$this->article($admin,$cover,'Featured second article');
        $page=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Test Page','access_token'=>'test','verified_at'=>now()]);
        $items=$this->getJson(route('admin.social-media.content.search',['type'=>'article','q'=>'Featured']))->assertOk()->json('items');
        $refs=array_column(array_column($items,'featured_photo'),'ref');
        $this->assertCount(2,$refs);
        $payload=['page_ids'=>[$page->id],'body'=>'Public promotion'];
        $this->post(route('admin.social-media.posts.store'),$payload+['featured_refs'=>$refs])->assertSessionHasErrors('featured_refs');
        $this->post(route('admin.social-media.posts.store'),$payload+['featured_refs'=>[$refs[0]],'video_media_id'=>1])->assertSessionHasErrors('video');
        $this->post(route('admin.social-media.posts.store'),$payload+['featured_refs'=>[$refs[0]],'photos'=>array_map(fn($n)=>UploadedFile::fake()->image("photo$n.jpg",20,20),range(1,4))])->assertSessionHasErrors('photos');
        $this->assertDatabaseCount('social_publishing_posts',0);
        $this->post(route('admin.social-media.posts.store'),$payload+['featured_refs'=>[$refs[0]]])->assertRedirect();
        $post=SocialPublishingPost::sole();
        $this->assertSame('image/jpeg',$post->photos[0]['mime']);
        $this->assertSame('image/jpeg',getimagesizefromstring(app(SocialPostPhotos::class)->bytes($post->photos[0]))['mime']);
        $this->assertSame($original,Storage::disk('local')->get($cover->path));
        Http::assertNothingSent();
    }

    public function test_member_and_facebook_share_featured_snapshot_and_member_accepts_library_photo(): void
    {
        config()->set('filesystems.managed','local');
        config()->set('social-publishing.linkedin_member_images_enabled',true);
        Storage::fake('local');
        Http::fake();
        $admin=User::factory()->create(['role'=>'admin']);
        $this->actingAs($admin);
        $cover=$this->cover($admin,'image/webp');
        $original=Storage::disk('local')->get($cover->path);
        $this->article($admin,$cover,'LinkedIn featured WebP');
        $page=SocialPublishingPage::create(['provider'=>'facebook','page_id'=>'123','name'=>'Test Page','access_token'=>'test','verified_at'=>now()]);
        $member=SocialPublishingPage::create(['provider'=>'linkedin-member','page_id'=>'Member_A7','name'=>'Member','access_token'=>'member-token','connected_by'=>$admin->id,'verified_at'=>now(),'token_expires_at'=>now()->addHour()]);
        $ref=$this->getJson(route('admin.social-media.content.search',['type'=>'article','q'=>'LinkedIn featured']))->assertOk()->json('items.0.featured_photo.ref');
        $this->get(route('admin.social-media.create'))->assertOk()->assertSee('data-member-images="1"',false);
        $this->post(route('admin.social-media.posts.store'),['page_ids'=>[$page->id,$member->id],'body'=>'Mixed promotion','featured_refs'=>[$ref]])->assertRedirect();
        $posts=SocialPublishingPost::orderBy('id')->get();
        $this->assertCount(2,$posts);
        $this->assertSame($posts[0]->photos,$posts[1]->photos);
        $this->assertSame('image/jpeg',$posts[0]->photos[0]['mime']);
        $this->assertSame($original,Storage::disk('local')->get($cover->path));
        $library=$this->cover($admin);
        $this->post(route('admin.social-media.posts.store'),['page_ids'=>[$member->id],'body'=>'Library promotion','media_ids'=>[$library->id]])->assertRedirect();
        $post=SocialPublishingPost::latest('id')->firstOrFail();
        $this->assertSame($member->id,$post->social_publishing_page_id);
        $this->assertSame(Storage::disk('local')->get($library->path),app(SocialPostPhotos::class)->bytes($post->photos[0]));
        $this->post(route('admin.social-media.posts.store'),['page_ids'=>[$page->id,$member->id],'body'=>'Too many','featured_refs'=>[$ref],'media_ids'=>[$library->id]])->assertSessionHasErrors('body');
        $this->assertDatabaseCount('social_publishing_posts',3);
        Http::assertNothingSent();
    }
}
