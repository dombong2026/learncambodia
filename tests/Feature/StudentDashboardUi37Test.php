<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseBookmark;
use App\Models\CourseEnrollment;
use App\Models\CourseExam;
use App\Models\ExamAttempt;
use App\Models\ExamType;
use App\Models\LessonProgress;
use App\Models\PracticeAttempt;
use App\Models\User;
use App\Support\DashboardInsights;
use App\Support\DashboardShowcase;
use Database\Seeders\CategorySeeder;
use Database\Seeders\CefrLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StudentDashboardUi37Test extends TestCase
{
    use RefreshDatabase;

    public function test_new_learner_has_honest_empty_states_and_a_catalogue_action(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $data = DashboardInsights::student($student);
        $showcase = DashboardShowcase::forRole('student', $data, $student);

        $this->assertCount(0, $data['activeCourses']);
        $this->assertCount(0, $data['recentResults']);
        $this->assertSame(0, $data['savedCount']);
        $this->assertCount(7, $data['studyWeek']);
        $this->assertSame(0, count(array_filter($data['studyWeek'], fn ($day) => $day['active'])));
        $this->assertSame(route('account.courses.index'), $showcase['feature_url']);
        $this->assertSame(route('account.progress.index'), $showcase['status_url']);

        $this->actingAs($student)->get(route('account.overview', ['lang' => 'en']))
            ->assertOk()
            ->assertSee('data-student-learning-panels', false)
            ->assertSee(__('student_dashboard.no_results'))
            ->assertSee(__('saved_courses.empty'))
            ->assertSee(__('student_dashboard.active_days', ['count' => 0]));
    }

    public function test_dashboard_reuses_owned_learning_records_and_discoverable_recommendations(): void
    {
        $this->seed([CategorySeeder::class, CefrLevelSeeder::class]);
        $student = User::factory()->create(['role' => 'student']);
        $other = User::factory()->create(['role' => 'student']);
        $author = User::factory()->create(['role' => 'admin']);
        $category = Category::where('code', 'GE')->valueOrFail('id');
        $otherCategory = Category::where('code', 'BE')->valueOrFail('id');

        $makeCourse = fn (string $slug, int $categoryId, string $status = 'published') => Course::create([
            'slug' => $slug, 'title' => $slug, 'summary' => 'Dashboard acceptance fixture',
            'description' => 'Synthetic course', 'category_id' => $categoryId, 'created_by' => $author->id,
            'status' => $status, 'published_at' => $status === 'published' ? now()->subMinute() : null,
            'delivery_mode' => 'online', 'cefr_level' => 'A1',
        ]);
        $course = $makeCourse('ui37-enrolled', $category);
        $saved = $makeCourse('ui37-saved', $category);
        $related = $makeCourse('ui37-related', $category);
        $unrelated = $makeCourse('ui37-other-category', $otherCategory);
        $draft = $makeCourse('ui37-private-draft', $category, 'draft');
        $pending = $makeCourse('ui37-pending', $category);

        $own = CourseEnrollment::create(['course_id' => $course->id, 'student_id' => $student->id, 'status' => 'approved']);
        $foreign = CourseEnrollment::create(['course_id' => $course->id, 'student_id' => $other->id, 'status' => 'approved']);
        CourseEnrollment::create(['course_id' => $pending->id, 'student_id' => $student->id, 'status' => 'pending']);
        $module = $course->modules()->create(['title' => 'Module 1', 'position' => 1]);
        $first = $module->lessons()->create(['title' => 'First lesson', 'content' => 'Fixture', 'position' => 1, 'duration_minutes' => 10]);
        $next = $module->lessons()->create(['title' => 'Next lesson', 'content' => 'Fixture', 'position' => 2, 'duration_minutes' => 10]);
        LessonProgress::create(['enrollment_id' => $own->id, 'lesson_id' => $first->id, 'completed_at' => now()]);
        LessonProgress::create(['enrollment_id' => $foreign->id, 'lesson_id' => $next->id, 'completed_at' => now()->subDay()]);
        $own->rememberLesson($next);

        CourseBookmark::create(['course_id' => $saved->id, 'student_id' => $student->id]);
        CourseBookmark::create(['course_id' => $draft->id, 'student_id' => $student->id]);
        CourseBookmark::create(['course_id' => $related->id, 'student_id' => $other->id]);

        $quiz = $course->quizzes()->create(['title' => 'Course practice fixture', 'position' => 1, 'passing_percent' => 70]);
        PracticeAttempt::create(['course_quiz_id' => $quiz->id, 'enrollment_id' => $own->id,
            'correct_count' => 8, 'question_count' => 10, 'score_percent' => 80, 'passed' => true, 'submitted_at' => now()]);
        PracticeAttempt::create(['course_quiz_id' => $quiz->id, 'enrollment_id' => $foreign->id,
            'correct_count' => 3, 'question_count' => 10, 'score_percent' => 30, 'passed' => false, 'submitted_at' => now()->subDay()]);

        $type = ExamType::create(['name' => 'UI37 quiz type', 'kind' => 'quiz']);
        $exam = CourseExam::create(['exam_type_id' => $type->id, 'title' => 'Standalone quiz fixture',
            'kind' => 'quiz', 'viewer_mode' => 'specialized', 'questions' => [], 'time_limit' => 20,
            'passing_percent' => 70, 'attempt_limit' => 2, 'published' => true]);
        $makeAttempt = fn (User $actor, string $title, $date, ?int $score) => ExamAttempt::create([
            'course_exam_id' => $exam->id, 'student_id' => $actor->id,
            'snapshot' => ['title' => $title, 'kind' => 'quiz', 'viewer_mode' => 'specialized'],
            'answers' => [], 'expires_at' => now()->addHour(), 'submitted_at' => $date, 'score' => $score,
            'passed' => $score !== null && $score >= 70,
        ]);
        $attempt = $makeAttempt($student, 'My submitted quiz', now()->subDays(2), 90);
        $makeAttempt($other, 'Foreign private result', now()->subDay(), 20);
        $makeAttempt($student, 'Unsubmitted result', null, null);

        $courseType = ExamType::create(['name' => 'UI37 exam type', 'kind' => 'exam']);
        $courseExam = CourseExam::create(['course_id' => $course->id, 'exam_type_id' => $courseType->id,
            'title' => 'Course exam fixture', 'kind' => 'exam', 'questions' => [], 'time_limit' => 60,
            'passing_percent' => 70, 'attempt_limit' => 2, 'published' => true]);
        $makeCourseAttempt = fn (CourseEnrollment $enrollment, string $title, int $score) => ExamAttempt::create([
            'course_exam_id' => $courseExam->id, 'course_enrollment_id' => $enrollment->id,
            'student_id' => null, 'snapshot' => ['title' => $title, 'kind' => 'exam', 'viewer_mode' => 'default'],
            'answers' => [], 'expires_at' => now()->addHour(), 'submitted_at' => now()->subDays(3),
            'score' => $score, 'passed' => $score >= 70,
        ]);
        $courseAttempt = $makeCourseAttempt($own, 'My course exam', 85);
        $makeCourseAttempt($foreign, 'Foreign course exam', 25);

        $data = DashboardInsights::student($student);
        $showcase = DashboardShowcase::forRole('student', $data, $student);
        $this->assertSame([$own->id], $data['activeCourses']->modelKeys());
        $this->assertSame(1, (int) $data['activeCourses']->first()->completed_lessons_count);
        $this->assertSame(2, (int) $data['activeCourses']->first()->course->lessons_count);
        $this->assertSame(route('account.enrollments.show', $own), $showcase['feature_url']);
        $this->assertSame(1, $data['savedCount']);
        $this->assertSame([$saved->id], $data['savedCourses']->pluck('course_id')->all());
        $this->assertSame([$related->id, $unrelated->id], $data['recommendations']->modelKeys());
        $this->assertSame([80, 90, 85], $data['recentResults']->pluck('score')->map(fn ($score) => (int) $score)->all());
        $this->assertSame(route($attempt->resultRoute(), $attempt), $data['recentResults'][1]['url']);
        $this->assertSame(route('account.exam-attempts.show', [$own, $courseAttempt]), $data['recentResults']->last()['url']);
        $this->assertSame(3, count(array_filter($data['studyWeek'], fn ($day) => $day['active'])));
        $this->assertFalse($data['studyWeek'][5]['active']);

        $this->actingAs($student)->get(route('account.overview', ['lang' => 'en']))
            ->assertOk()->assertSee('My submitted quiz')->assertSee('Course practice fixture')->assertSee('My course exam')
            ->assertSee('ui37-saved')->assertSee('ui37-related')
            ->assertDontSee('Foreign private result')->assertDontSee('Unsubmitted result')->assertDontSee('Foreign course exam')
            ->assertDontSee('ui37-private-draft');
    }
}
