<?php

namespace Tests\Feature;

use App\Models\ContentEntry;
use App\Models\CourseExam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SocialPublishingContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_search_only_returns_public_titles_and_canonical_links(): void
    {
        Http::fake();
        $admin = User::factory()->create(['role'=>'admin']);
        $this->actingAs($admin);
        $article = ContentEntry::create(['type'=>'post','title'=>'Social picker article','slug'=>'social-picker-article','status'=>'published','published_at'=>now(),'created_by'=>$admin->id,'body'=>'Private body sentinel']);
        ContentEntry::create(['type'=>'post','title'=>'Social picker draft','slug'=>'social-picker-draft','status'=>'draft','created_by'=>$admin->id]);
        $quiz = CourseExam::create(['kind'=>'quiz','title'=>'Social picker quiz','published'=>true,'questions'=>[],'time_limit'=>20,'passing_percent'=>70,'attempt_limit'=>2]);
        CourseExam::create(['kind'=>'exam','title'=>'Social picker hidden exam','published'=>false,'questions'=>[],'time_limit'=>20,'passing_percent'=>70,'attempt_limit'=>2]);
        $this->getJson(route('admin.social-media.content.search',['type'=>'article','q'=>'Social picker']))->assertOk()
            ->assertJsonCount(1,'items')->assertJsonPath('items.0.title',$article->title)
            ->assertJsonPath('items.0.url',route('articles.show',$article->getRouteKey()))
            ->assertJsonMissing(['title'=>'Social picker draft'])->assertJsonMissing(['body'=>'Private body sentinel']);
        $this->getJson(route('admin.social-media.content.search',['type'=>'assessment','q'=>'Social picker']))->assertOk()
            ->assertJsonCount(1,'items')->assertJsonPath('items.0.url',$quiz->publicUrl())
            ->assertJsonMissing(['title'=>'Social picker hidden exam']);
        $this->getJson(route('admin.social-media.content.search',['type'=>'invalid']))->assertUnprocessable();
        $this->actingAs(User::factory()->create(['role'=>'admin','admin_permissions'=>['media']]));
        $this->getJson(route('admin.social-media.content.search'))->assertForbidden();
        Http::assertNothingSent();
    }
}
