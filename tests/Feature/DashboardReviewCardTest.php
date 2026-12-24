<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseExam;
use App\Models\ExamAttempt;
use App\Models\ExamType;
use App\Models\LessonProgress;
use App\Models\PracticeAttempt;
use App\Support\DashboardInsights;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DashboardReviewCardTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        return $user;
    }

    public function test_admin_review_cards_keep_real_counts_icons_and_links_without_redundant_copy(): void
    {
        $this->seed(CategorySeeder::class);
        Course::create([
            'category_id' => Category::where('code', 'GE')->firstOrFail()->id,
            'slug' => 'pending-review-card-test',
            'title' => 'Pending review card test',
            'summary' => 'A real pending record for the review count.',
            'description' => 'Course description.',
            'status' => 'pending_review',
        ]);

        $html = $this->actingAs($this->account('admin'))->get('/dashboard?lang=en')
            ->assertOk()->assertSee('data-dashboard-card-grid', false)
            ->assertDontSee(__('dashboard.review_note'))
            ->getContent();

        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $rows = $xpath->query('//*[@data-dashboard-review-row]');
        $this->assertCount(4, $rows);
        $this->assertSame(4, $xpath->query('//*[@data-dashboard-card-grid]/section')->length);

        foreach (['Course reviews', 'Enrollment reviews', 'Homework reviews', 'Appearance reviews'] as $index => $label) {
            $row = $rows->item($index);
            $this->assertStringContainsString($label, $row->textContent);
            $this->assertStringNotContainsString(__('dashboard.awaiting_review'), $row->textContent);
            $this->assertSame(1, $xpath->query('.//*[local-name()="svg"]', $row)->length);
            $this->assertSame($index === 0 ? '1' : '0', trim($xpath->query('.//*[@data-dashboard-review-count]', $row)->item(0)->textContent));
            $this->assertStringStartsWith(url('/dashboard'), $row->getAttribute('href'));
        }

        $this->assertSame(route('admin.reviews.index', ['focus' => 'courses', 'lang' => 'en']), $rows->item(0)->getAttribute('href'));
    }

    public function test_admin_activity_uses_real_records_and_excludes_drafts_unsubmitted_and_old_attempts(): void
    {
        $this->seed(CategorySeeder::class);
        $student = $this->account('student');
        $admin = $this->account('admin');
        $course = Course::create([
            'category_id' => Category::where('code', 'GE')->firstOrFail()->id,
            'slug' => 'admin-dashboard-activity', 'title' => 'Dashboard activity fixture',
            'summary' => 'Synthetic course', 'description' => 'Synthetic course',
            'status' => 'published', 'published_at' => now(),
        ]);
        $enrollment = CourseEnrollment::create(['course_id'=>$course->id,'student_id'=>$student->id,'status'=>'approved']);
        $module = $course->modules()->create(['title'=>'Module','position'=>1]);
        $lesson = $module->lessons()->create(['title'=>'Lesson','content'=>'Fixture','position'=>1,'duration_minutes'=>5]);
        LessonProgress::create(['enrollment_id'=>$enrollment->id,'lesson_id'=>$lesson->id,'completed_at'=>now()]);
        $practice = $course->quizzes()->create(['title'=>'Practice','position'=>1,'passing_percent'=>70]);
        PracticeAttempt::create(['course_quiz_id'=>$practice->id,'enrollment_id'=>$enrollment->id,
            'correct_count'=>1,'question_count'=>1,'score_percent'=>100,'passed'=>true,'submitted_at'=>now()]);

        $makeAssessment = function (string $kind, bool $published): CourseExam {
            $type = ExamType::firstOrCreate(['kind'=>$kind,'name'=>'Dashboard activity type']);
            return CourseExam::create(['kind'=>$kind,'exam_type_id'=>$type->id,'title'=>'Dashboard activity '.$kind,
                'questions'=>[],'time_limit'=>5,'passing_percent'=>70,'attempt_limit'=>2,'published'=>$published]);
        };
        $exam = $makeAssessment('exam', true);
        $quiz = $makeAssessment('quiz', true);
        $makeAssessment('quiz', false);
        $makeAssessment('exam', true)->delete();
        $attempt = fn (array $data) => ExamAttempt::create($data + [
            'course_exam_id'=>$exam->id, 'snapshot'=>['title'=>'Fixture'], 'answers'=>[], 'expires_at'=>now()->addHour(),
        ]);
        $attempt(['student_id'=>$student->id,'submitted_at'=>now()->subDay()]);
        $attempt(['course_enrollment_id'=>$enrollment->id,'submitted_at'=>now()->subDays(2)]);
        $attempt(['course_exam_id'=>$quiz->id,'guest_browser'=>'fixture-guest','submitted_at'=>now()]);
        $attempt(['guest_browser'=>'fixture-old','submitted_at'=>now()->subDays(7)]);
        $attempt(['student_id'=>$student->id,'submitted_at'=>null]);

        $data = DashboardInsights::admin();
        $this->assertSame([1,1,2,1], array_column($data['assessmentActivity'],'value'));
        $this->assertSame([1,1,1], array_column($data['learningActivity'],'value'));
        $html = $this->actingAs($admin)->get('/dashboard?lang=en')
            ->assertOk()->assertSee('Assessment activity')->assertSee('Learning activity')
            ->assertSee('data-dashboard-admin-performance',false)
            ->assertSee('css/admin-dashboard-insights.css?v=1',false)
            ->assertSee('data-dashboard-ring-value',false)->assertDontSee('fixture-guest')->getContent();
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $assessments = $xpath->query('//*[@data-dashboard-admin-summary="assessments"]//*[@data-dashboard-admin-stat]');
        $this->assertCount(4, $assessments);
        $this->assertSame(route('admin.exams.index'), $assessments->item(0)->getAttribute('href'));
        $this->assertSame(route('admin.quizzes-manager.index'), $assessments->item(1)->getAttribute('href'));
        $this->assertSame('div', $assessments->item(2)->tagName);
        $this->assertSame('div', $assessments->item(3)->tagName);
        $this->assertCount(3, $xpath->query('//*[@data-dashboard-admin-summary="learning"]//*[@data-dashboard-admin-stat]'));
        $this->actingAs($student)->get('/dashboard')->assertForbidden();
    }

    public function test_other_roles_keep_their_existing_timeline_and_shared_card_grid(): void
    {
        foreach (['student' => '/account', 'instructor' => '/instructor', 'developer' => '/developer'] as $role => $url) {
            $this->actingAs($this->account($role))->get($url.'?lang=en')
                ->assertOk()->assertSee('data-dashboard-card-grid', false)
                ->assertDontSee('data-dashboard-review-row', false)
                ->assertDontSee('data-dashboard-admin-summary', false)
                ->assertDontSee('admin-dashboard-insights.css', false)
                ->assertDontSee(__('dashboard.review_note'));
        }
    }
}
