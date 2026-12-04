<?php

namespace Tests\Feature;

use App\Models\ContentEntry;
use App\Models\CourseExam;
use App\Models\ExamType;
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
        ContentEntry::create(['type'=>'post','title'=>'Social picker draft','slug'=>'social-picker-draft','status'=>'draft','created_by'=>$admin->id,'body'=>'Unpublished article fixture']);
        $quizType = ExamType::firstOrCreate(['kind'=>'quiz','name'=>'Social picker QA quiz']);
        $examType = ExamType::firstOrCreate(['kind'=>'exam','name'=>'Social picker QA exam']);
        $assessmentDefaults = [
            'course_id'=>null, 'pricing'=>null, 'guest_enabled'=>false,
            'time_limit'=>20, 'passing_percent'=>70, 'attempt_limit'=>2,
            'shuffle'=>false, 'gamified'=>false, 'live_feedback'=>true,
            'questions'=>[['format'=>'choice','prompt'=>'Private question sentinel','a'=>'First','b'=>'Second',
                'correct'=>'a','points'=>2,'feedback'=>'Private feedback sentinel']],
        ];
        $quiz = CourseExam::create(['kind'=>'quiz','exam_type_id'=>$quizType->id,'title'=>'Social picker quiz','published'=>true] + $assessmentDefaults);
        CourseExam::create(['kind'=>'exam','exam_type_id'=>$examType->id,'title'=>'Social picker hidden exam','published'=>false] + $assessmentDefaults);
        $this->getJson(route('admin.social-media.content.search',['type'=>'article','q'=>'Social picker']))->assertOk()
            ->assertJsonCount(1,'items')->assertJsonPath('items.0.title',$article->title)
            ->assertJsonPath('items.0.url',route('articles.show',$article->getRouteKey()))
            ->assertJsonMissing(['title'=>'Social picker draft'])->assertJsonMissing(['body'=>'Private body sentinel']);
        $this->getJson(route('admin.social-media.content.search',['type'=>'assessment','q'=>'Social picker']))->assertOk()
            ->assertJsonCount(1,'items')->assertJsonPath('items.0.url',$quiz->publicUrl())
            ->assertJsonMissing(['title'=>'Social picker hidden exam'])
            ->assertJsonStructure(['items'=>[['type','title','url']],'has_more'])
            ->assertJsonMissingPath('items.0.questions')->assertDontSee('Private question sentinel');
        $this->getJson(route('admin.social-media.content.search',['type'=>'invalid']))->assertUnprocessable();
        $this->actingAs(User::factory()->create(['role'=>'admin','admin_permissions'=>['media']]));
        $this->getJson(route('admin.social-media.content.search'))->assertForbidden();
        Http::assertNothingSent();
    }
}
