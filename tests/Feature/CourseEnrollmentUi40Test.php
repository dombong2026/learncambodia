<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\User;
use App\Support\CoursePricing;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CourseEnrollmentUi40Test extends TestCase
{
    use RefreshDatabase;

    private function course(string $title, ?array $pricing = null): Course
    {
        return Course::create([
            'category_id' => Category::where('code', 'GE')->valueOrFail('id'),
            'title' => $title, 'slug' => str($title)->slug()->toString(),
            'summary' => 'Enrollment overview fixture', 'description' => 'Published course details',
            'status' => 'published', 'published_at' => now(), 'pricing' => $pricing,
        ]);
    }

    public function test_paid_and_membership_requests_show_recorded_terms_and_preserve_review_controls(): void
    {
        $this->seed(CategorySeeder::class);
        $student = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $paid = $this->course('UI40 paid request', ['model' => 'paid', 'strategy' => 'fixed', 'currency' => 'USD', 'base_minor' => 1234]);
        $membership = $this->course('UI40 membership request', ['model' => 'membership', 'plan' => 'QA Gold']);
        $this->actingAs($student);
        foreach ([$paid, $membership] as $course) {
            $url = route('account.enrollments.store', $course);
            // Submit the exact quote rendered from persisted data. MySQL JSON
            // may reorder object keys compared with the newly created model.
            $page = $this->get(route('courses.show', $course))->assertOk()->assertSee('Request enrollment');
            $document = new \DOMDocument();
            @$document->loadHTML($page->getContent(), LIBXML_NONET);
            $fields = (new \DOMXPath($document))->query('//input[@name="pricing_quote"]');
            $this->assertCount(1, $fields);
            $quote = $fields->item(0)->getAttribute('value');
            $this->assertSame(json_encode(CoursePricing::quote($course->fresh()->pricing), JSON_THROW_ON_ERROR), $quote);
            $this->post($url, ['pricing_quote' => '{}'])->assertConflict();
            $this->post($url, ['pricing_quote' => $quote])->assertRedirect(route('account.enrollments.index'));
            $request = CourseEnrollment::where('course_id', $course->id)->sole();
            $this->assertSame('pending', $request->status);
            $this->get(route('account.enrollments.show', $request))->assertForbidden();
        }

        $paid->update(['pricing' => ['model' => 'paid', 'strategy' => 'fixed', 'currency' => 'USD', 'base_minor' => 2300]]);
        $this->get(route('courses.show', $paid))->assertOk()->assertSee('USD 23.00')
            ->assertSee('Terms recorded at request submission')->assertSee('USD 12.34')
            ->assertSee('data-enrollment-status="pending"', false);
        $this->get(route('account.enrollments.index'))->assertOk()->assertSee('Requested terms: USD 12.34')->assertSee('QA Gold')
            ->assertSee('Awaiting administrator review')->assertSee('data-enrollment-summary', false);
        $request = CourseEnrollment::where('course_id', $membership->id)->sole();
        $this->actingAs($admin)->postJson(route('admin.reviews.enrollment', $request), ['decision' => 'approve'])
            ->assertUnprocessable()->assertJsonValidationErrors('pricing_reference');
        $this->post(route('admin.reviews.enrollment', $request), ['decision' => 'decline', 'note' => 'Private reviewer note'])->assertRedirect();
        $this->actingAs($student)->get(route('courses.show', $membership))->assertOk()
            ->assertSee('Enrollment declined')->assertSee('data-enrollment-status="declined"', false)
            ->assertDontSee('Private reviewer note');
        $this->get(route('account.enrollments.show', $request))->assertForbidden();
        $this->assertDatabaseCount('course_enrollments', 2);
    }

    public function test_free_enrollment_preserves_language_and_exposes_own_resume_links_only(): void
    {
        $this->seed(CategorySeeder::class);
        $course = $this->course('UI40 free course');
        $module = $course->modules()->create(['title' => 'First module', 'position' => 1]);
        $lesson = $module->lessons()->create(['title' => 'First lesson', 'content' => 'Private learning material', 'position' => 1, 'duration_minutes' => 5]);
        $student = User::factory()->create();
        $other = User::factory()->create();
        $private = $this->course('Other learner only');
        $otherEnrollment = CourseEnrollment::create(['course_id' => $private->id, 'student_id' => $other->id, 'status' => 'approved']);
        $response = $this->actingAs($student)->post(route('account.enrollments.store', [$course, 'lang' => 'zh']));
        $enrollment = CourseEnrollment::where('student_id', $student->id)->sole();
        $response->assertRedirect(route('account.enrollments.show', [$enrollment, 'lang' => 'zh']));
        $this->assertSame('approved', $enrollment->status);
        $this->assertNull($enrollment->pricing_quote);
        $this->get(route('account.enrollments.show', [$enrollment, 'lang' => 'zh']))
            ->assertRedirect(route('account.lessons.watch', [$enrollment, $lesson, 'lang' => 'zh']));
        $enrollment->rememberLesson($lesson);
        $enrollment->markStarted();
        $this->get(route('courses.show', [$course, 'lang' => 'en']))->assertOk()->assertSee('Continue learning')
            ->assertSee('data-enrollment-status="approved"', false);
        $this->get(route('account.enrollments.index', ['lang' => 'en']))->assertOk()
            ->assertSee('Continue learning')->assertSee('View curriculum')->assertDontSee($private->title)
            ->assertViewHas('enrollmentCounts', fn ($counts) => (int) $counts->get('approved') === 1);
        $this->get(route('account.enrollments.index', ['lang' => 'zh']))->assertOk()->assertSee('我的报名');
        $this->get(route('account.enrollments.show', $otherEnrollment))->assertNotFound();
        $this->post(route('account.enrollments.store', $course))->assertConflict();
        $this->assertDatabaseCount('course_enrollments', 2);
    }

    public function test_cancelled_and_unavailable_enrollments_do_not_offer_lesson_access(): void
    {
        $this->seed(CategorySeeder::class);
        $student = User::factory()->create();
        $course = $this->course('UI40 cancelled course');
        $unavailable = $this->course('UI40 unavailable course');
        $cancelled = CourseEnrollment::create(['course_id' => $course->id, 'student_id' => $student->id, 'status' => 'cancelled']);
        $blocked = CourseEnrollment::create(['course_id' => $unavailable->id, 'student_id' => $student->id, 'status' => 'approved']);
        $unavailable->update(['status' => 'draft', 'published_at' => null]);
        $this->actingAs($student)->get(route('account.enrollments.index', ['lang' => 'en']))
            ->assertOk()->assertSee('Cancelled')->assertSee('Course content is currently unavailable.')
            ->assertDontSee('href="'.route('account.enrollments.show', $cancelled), false)
            ->assertDontSee('href="'.route('account.enrollments.show', $blocked), false)
            ->assertSee('action="'.e(route('account.enrollments.cancel', [$blocked, 'lang' => 'en'])).'"', false);
        $this->get(route('account.enrollments.show', $cancelled))->assertForbidden();
        $this->get(route('account.enrollments.show', $blocked))->assertNotFound();
    }
}
