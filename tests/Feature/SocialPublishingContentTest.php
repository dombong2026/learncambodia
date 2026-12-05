<?php

namespace Tests\Feature;

use App\Models\ContentEntry;
use App\Models\Category;
use App\Models\Course;
use App\Models\EditorMedia;
use App\Models\LibraryItem;
use Illuminate\Support\Str;
use App\Models\CourseExam;
use App\Models\ExamType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SocialPublishingContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_content_search_returns_public_promotional_copy_and_canonical_links(): void
    {
        Http::fake();
        $admin = User::factory()->create(['role'=>'admin']);
        $this->actingAs($admin);
        $article = ContentEntry::create(['type'=>'post','title'=>'Social picker article','slug'=>'social-picker-article','status'=>'published','published_at'=>now(),'created_by'=>$admin->id,'body'=>'Private body sentinel','summary'=>'<p>Build your reading skills &amp; confidence.</p>']);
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
            ->assertJsonMissing(['title'=>'Social picker draft'])->assertJsonMissing(['body'=>'Private body sentinel'])
            ->assertJsonPath('items.0.post_text', fn($text)=>str_contains($text,'Build your reading skills & confidence.') && str_contains($text,'Read the article') && !str_contains($text,'<p>') && !str_contains($text,'Private body sentinel'));
        $this->getJson(route('admin.social-media.content.search',['type'=>'assessment','q'=>'Social picker']))->assertOk()
            ->assertJsonCount(1,'items')->assertJsonPath('items.0.url',$quiz->publicUrl())
            ->assertJsonMissing(['title'=>'Social picker hidden exam'])
            ->assertJsonStructure(['items'=>[['type','title','url','post_text']],'has_more'])
            ->assertJsonMissingPath('items.0.questions')->assertDontSee('Private question sentinel')->assertDontSee('Private feedback sentinel')
            ->assertJsonPath('items.0.post_text',fn($text)=>str_contains($text,'Questions: 1') && str_contains($text,'Duration (minutes): 20') && str_contains($text,'Allowed attempts: 2') && str_contains($text,'Passing score: 70%') && str_contains($text,$quiz->publicUrl()));
        $khmer = CourseExam::create(['kind'=>'exam','exam_type_id'=>$examType->id,'title'=>'សាកល្បងវិញ្ញាសា ASEAN','published'=>true,'content_language'=>'Khmer'] + $assessmentDefaults);
        $chinese = CourseExam::create(['kind'=>'exam','exam_type_id'=>$examType->id,'title'=>'中文知识考试','published'=>true,'content_language'=>'Chinese'] + $assessmentDefaults);
        $this->getJson(route('admin.social-media.content.search',['type'=>'exam','q'=>'ASEAN']))->assertOk()
            ->assertJsonCount(1,'items')->assertJsonPath('items.0.post_text',fn($text)=>str_contains($text,'ចំនួនសំណួរ: 1') && str_contains($text,$khmer->publicUrl()));
        $this->getJson(route('admin.social-media.content.search',['type'=>'exam','q'=>'中文']))->assertOk()
            ->assertJsonCount(1,'items')->assertJsonPath('items.0.post_text',fn($text)=>str_contains($text,'题目数量: 1') && str_contains($text,$chinese->publicUrl()));
        $category=Category::create(['code'=>'SMQA','slug'=>'social-picker-qa','name'=>'Social picker QA','description'=>'Public category fixture for the social content picker.','is_published'=>true,'sort_order'=>1,'group'=>'english-courses']);
        $course=Course::create(['category_id'=>$category->id,'title'=>'Social picker course','slug'=>'social-picker-course','summary'=>'Course public summary','description'=>'Public course description for the social content picker.','status'=>'published','published_at'=>now(),'created_by'=>$admin->id]);
        $file=EditorMedia::create(['context'=>'student-library','uploaded_by'=>$admin->id,'path'=>'editor-media/social-picker-book.pdf','mime'=>'application/pdf','original_name'=>'Book.pdf','size'=>20]);
        $book=new LibraryItem(['title'=>'Social picker book','kind'=>'book','access'=>'open','status'=>'published','language'=>'English','page_count'=>3,'author'=>'QA Author']);
        $book->public_id=(string)Str::ulid();$book->file()->associate($file);$book->save();
        CourseExam::create(['kind'=>'exam','exam_type_id'=>$examType->id,'title'=>'Social picker exam','published'=>true] + $assessmentDefaults);
        $items=$this->getJson(route('admin.social-media.content.search',['type'=>'all','q'=>'Social picker']))->assertOk()->assertJsonCount(5,'items')->json('items');
        $this->assertSame(['course','quiz','exam','article','book'],array_column($items,'type'));
        foreach(['course','quiz','exam','article','book'] as $kind){
            $this->getJson(route('admin.social-media.content.search',['type'=>$kind,'q'=>'Social picker']))->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.type',$kind);
        }
        $this->assertDatabaseCount('social_publishing_posts',0);
        $this->getJson(route('admin.social-media.content.search',['type'=>'invalid']))->assertUnprocessable();
        $this->actingAs(User::factory()->create(['role'=>'admin','admin_permissions'=>['media']]));
        $this->getJson(route('admin.social-media.content.search'))->assertForbidden();
        Http::assertNothingSent();
    }
}
