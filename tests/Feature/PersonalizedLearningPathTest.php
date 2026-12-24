<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseExam;
use App\Models\ExamAttempt;
use App\Models\ExamType;
use App\Models\LessonProgress;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\CefrLevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PersonalizedLearningPathTest extends TestCase
{
    use RefreshDatabase;

    private function course(string $title, string $level = 'A2', string $category = 'GE', string $status = 'published'): Course
    {
        return Course::create([
            'category_id' => Category::where('code', $category)->firstOrFail()->id,
            'title' => $title, 'slug' => str($title)->slug()->toString(),
            'summary' => 'Learning path test course', 'description' => 'Course details',
            'cefr_level' => $level, 'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
        ]);
    }

    private function enroll(User $student, Course $course, string $status = 'approved'): CourseEnrollment
    {
        return CourseEnrollment::create([
            'student_id' => $student->id, 'course_id' => $course->id, 'status' => $status,
        ]);
    }

    public function test_recommendations_prefer_approved_subject_and_level_and_resume_owned_progress(): void
    {
        $this->seed(CategorySeeder::class);
        $this->seed(CefrLevelSeeder::class);
        $student = User::factory()->create();
        $other = User::factory()->create();
        $course = $this->course('Current learning path');
        $enrollment = $this->enroll($student, $course);
        $module = $course->modules()->create(['title' => 'Module', 'position' => 1]);
        $first = $module->lessons()->create(['title' => 'First lesson', 'content' => 'Study', 'position' => 1, 'duration_minutes' => 10]);
        $second = $module->lessons()->create(['title' => 'Second lesson', 'content' => 'Study', 'position' => 2, 'duration_minutes' => 10]);
        LessonProgress::create(['enrollment_id' => $enrollment->id, 'lesson_id' => $first->id, 'completed_at' => now()]);
        $otherEnrollment = $this->enroll($other, $course);
        LessonProgress::create(['enrollment_id' => $otherEnrollment->id, 'lesson_id' => $second->id, 'completed_at' => now()]);

        $sameLevel = $this->course('Zebra same level');
        $otherLevel = $this->course('Alpha other level', 'B1');
        $pending = $this->enroll($student, $this->course('Pending request'), 'pending');
        $draft = $this->course('Private draft', 'A2', 'GE', 'draft');
        $response = $this->actingAs($student)->get(route('learning.recommendations', ['lang' => 'en']))
            ->assertOk()->assertSee('My learning path')->assertSee('1 of 2 lessons completed')
            ->assertSee('Course focus: A2')->assertSee('not a proficiency or placement result')
            ->assertDontSee($draft->title)->assertSee('data-learning-path-resume', false)
            ->assertViewHas('approvedCount', 1)->assertViewHas('completedLessons', 1)
            ->assertViewHas('focusLevel', 'A2')
            ->assertViewHas('resumeCourses', fn ($items) => $items->modelKeys() === [$enrollment->id])
            ->assertViewHas('suggestions', fn ($items) => $items->modelKeys() === [$sameLevel->id, $otherLevel->id]);
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertDatabaseCount('lesson_progress', 2);
        $this->assertDatabaseCount('course_enrollments', 3);
        $this->get(route('account.enrollments.show', $enrollment))
            ->assertRedirect(route('account.lessons.watch', [$enrollment, $second]));
        $this->get(route('account.enrollments.show', $pending))->assertForbidden();
    }

    private function assessment(string $title, string $kind = 'quiz'): CourseExam
    {
        $type = ExamType::firstOrCreate(['kind' => $kind, 'name' => 'Learning path '.$kind]);
        return CourseExam::create([
            'kind' => $kind, 'exam_type_id' => $type->id, 'title' => $title,
            'published' => true, 'live_feedback' => $kind === 'quiz', 'time_limit' => 30,
            'passing_percent' => 80, 'attempt_limit' => 2,
            'questions' => [['format' => 'choice', 'prompt' => 'Private question', 'a' => 'First', 'b' => 'Second', 'correct' => 'a', 'points' => 1]],
        ]);
    }

    private function attempt(User $student, CourseExam $exam, ?int $score, bool $passed, bool $submitted = true): ExamAttempt
    {
        return ExamAttempt::create([
            'course_exam_id' => $exam->id, 'student_id' => $student->id,
            'snapshot' => ['title' => $exam->title, 'kind' => $exam->kind, 'live_feedback' => $exam->live_feedback, 'questions' => $exam->questions],
            'answers' => ['b'], 'score' => $score, 'passed' => $passed,
            'expires_at' => now()->addMinutes(30), 'submitted_at' => $submitted ? now() : null,
        ]);
    }

    public function test_revision_only_links_own_recent_graded_failed_assessments(): void
    {
        $student = User::factory()->create();
        $other = User::factory()->create();
        $missedQuiz = $this->attempt($student, $this->assessment('Owned quiz to review'), 0, false);
        $missedExam = $this->attempt($student, $this->assessment('Owned exam to review', 'exam'), 0, false);
        $this->attempt($other, $this->assessment('Other private attempt'), 0, false);
        $this->attempt($student, $this->assessment('Ungraded attempt'), null, false);
        $this->attempt($student, $this->assessment('Active attempt'), null, false, false);
        $improved = $this->assessment('Already improved');
        $this->attempt($student, $improved, 0, false);
        $this->attempt($student, $improved, 100, true);
        $before = $missedQuiz->fresh()->getRawOriginal();
        $this->actingAs($student)->get(route('learning.recommendations', ['lang' => 'en']))
            ->assertOk()->assertSee('Owned quiz to review')->assertSee('Owned exam to review')
            ->assertSee('review=revision', false)->assertSee('review=mistakes', false)
            ->assertDontSee('Other private attempt')->assertDontSee('Ungraded attempt')
            ->assertDontSee('Active attempt')->assertDontSee('Already improved')->assertDontSee('Private question')
            ->assertViewHas('revisionAttempts', fn ($items) => $items->modelKeys() === [$missedExam->id, $missedQuiz->id]);
        $this->assertSame($before, $missedQuiz->fresh()->getRawOriginal());
        $this->assertDatabaseCount('exam_attempts', 7);
        $this->actingAs($other)->get(route('account.assessment-attempts.show', $missedQuiz))->assertNotFound();
    }

    public function test_guest_and_non_student_have_no_private_path_and_empty_student_can_discover_courses(): void
    {
        $this->seed(CategorySeeder::class);
        $this->seed(CefrLevelSeeder::class);
        $course = $this->course('Public discovery course');
        $student = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->get(route('learning.recommendations'))->assertOk()->assertSee($course->title)
            ->assertDontSee('data-learning-path-resume', false)->assertViewHas('student', null);
        $this->actingAs($admin)->get(route('learning.recommendations'))->assertOk()
            ->assertDontSee('data-learning-path-resume', false)->assertViewHas('student', null);
        $this->actingAs($student)->get(route('learning.recommendations', ['lang' => 'en']))->assertOk()
            ->assertSee('No approved courses yet.')->assertSee($course->title)->assertViewHas('approvedCount', 0)
            ->assertViewHas('focusLevel', null);
        $this->assertDatabaseCount('course_enrollments', 0);
    }
}
