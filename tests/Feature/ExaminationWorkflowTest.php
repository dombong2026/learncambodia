<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CertificateTemplate;
use App\Models\CertificateType;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\CourseExam;
use App\Models\ExamAttempt;
use App\Models\ExamType;
use App\Models\IssuedCertificate;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ExaminationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_assessment_details_keep_native_boolean_fields_with_switch_accessibility(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach (['admin.exams', 'admin.quizzes-manager'] as $manager) {
            $response = $this->get(route($manager.'.create'))->assertOk()
                ->assertSee('data-assessment-details', false)
                ->assertSee('assessment-builder-layout.css', false)
                ->assertSee('name="featured_kind"', false)
                ->assertSee('name="time_limit"', false)
                ->assertSee('name="passing_percent"', false)
                ->assertSee('name="attempt_limit"', false);
            foreach (['shuffle', 'gamified', 'live_feedback', 'published'] as $key) {
                $response->assertSee('type="hidden" name="'.$key.'" value="0"', false)
                    ->assertSee('type="checkbox" role="switch" name="'.$key.'" value="1"', false);
            }
        }
    }

    public function test_exam_featured_image_can_be_selected_published_and_removed(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        foreach (['admin.exams', 'admin.quizzes-manager'] as $manager) {
            $this->get(route($manager.'.create'))->assertOk()
                ->assertSeeInOrder(['Featured media', 'Select from Media Library', 'Instructions, activities']);
        }
        $asset = $this->postJson('/dashboard/media-library', [
            'file' => UploadedFile::fake()->image('cover.png'),
        ])->assertCreated()->json();
        $type = ExamType::create(['name' => 'Progress', 'kind' => 'exam']);
        $data = [
            'title' => 'Exam with cover', 'exam_type_id' => $type->id, 'time_limit' => 30,
            'passing_percent' => 70, 'attempt_limit' => 1,
            'questions' => [['prompt' => 'Choose A', 'a' => 'A', 'b' => 'B', 'correct' => 'a', 'points' => 1]],
        ];
        $this->post(route('admin.exams.store'), $data + [
            'featured_kind' => 'image', 'featured_media_id' => $asset['id'], 'featured_alt' => 'Study desk',
        ])->assertSessionHasNoErrors();
        $exam = CourseExam::sole();
        $this->get(route('admin.exams.edit', $exam))->assertOk()->assertSee('cover.png')->assertSee('Study desk');
        $url = route('editor-media.show', $asset['id']);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.exams.update', $exam), $data + ['published' => true])
            ->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertOk();
        $this->get($exam->publicUrl())->assertOk()->assertSee('Study desk');
        $this->actingAs($admin)->patch(route('admin.exams.update', $exam), $data + ['featured_kind' => 'none'])
            ->assertSessionHasNoErrors();
        $this->assertNull($exam->fresh()->featured_media_id);
    }

    public function test_course_review_is_available_to_its_admin_or_superadmin_author(): void
    {
        foreach (['admin' => 'approve', 'superadmin' => 'reject'] as $role => $decision) {
            $account = User::factory()->create(['role' => $role]);
            $course = $this->course($account, $role);
            $this->actingAs($account)->post(route('admin.course-builder.submit', $course))->assertRedirect();
            $this->get('/dashboard/reviews?focus=courses&lang=en')->assertOk()
                ->assertSee('Review &amp; Approvals', false)->assertDontSee('Review &amp;amp; Approvals', false)
                ->assertSee('Course Manager')->assertSee('Examination');
            $this->post(route('admin.reviews.course', $course), ['decision' => $decision, 'note' => 'Academic review'])->assertRedirect();
            $this->assertSame($decision === 'approve' ? 'published' : 'rejected', $course->fresh()->status);
            $this->assertSame($account->id, $course->fresh()->reviewed_by);
        }
    }

    public function test_exam_and_certificate_full_workflow(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'superadmin']);
        $course = $this->course($admin, 'course');
        $course->update(['status' => 'published', 'published_at' => now()->subMinute()]);
        $learner = User::factory()->create();
        $other = User::factory()->create();
        $enrollment = CourseEnrollment::create(['course_id'=>$course->id, 'student_id'=>$learner->id, 'status'=>'approved']);
        $this->actingAs($admin);
        $this->post(route('admin.exam-types.store'), ['name'=>'Final exam'])->assertSessionHasNoErrors();
        $type = ExamType::sole();
        $this->patch(route('admin.exam-types.update', $type), ['name'=>'Course final'])->assertSessionHasNoErrors();
        $this->get(route('admin.exams.create'))->assertOk()->assertSee('Course final');
        $upload = $this->postJson(route('editor-media.store'), [
            'context' => 'exam', 'file' => UploadedFile::fake()->createWithContent('guide.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertCreated();
        $resource = $upload->json('url');
        $data = [
            'title'=>'End of course exam', 'course_id'=>$course->id, 'exam_type_id'=>$type->id,
            'instructions_html'=>'<h2>Read the guide</h2><a data-resource="file" href="'.$resource.'">Guide</a><script>alert(1)</script>',
            'published'=>true, 'gamified'=>true, 'time_limit'=>30, 'passing_percent'=>70, 'attempt_limit'=>1,
            'questions'=>[
                ['prompt'=>'Choose the example', 'a'=>'An example', 'b'=>'An alternative', 'correct'=>'a', 'points'=>5],
                ['format'=>'boolean', 'prompt'=>'Is this an exercise?', 'correct'=>'true', 'points'=>2],
                ['format'=>'short', 'prompt'=>'Name the country', 'correct'=>'Cambodia', 'points'=>3],
            ],
        ];
        $this->post(route('admin.exams.store'), $data)->assertSessionHasNoErrors();
        $exam = CourseExam::sole();
        $this->assertStringNotContainsString('<script>', $exam->instructions_html);
        $this->get(route('admin.exams.edit', $exam))->assertOk()->assertSee('Questions');
        $this->post(route('admin.certificate-types.store'), ['name'=>'Completion'])->assertSessionHasNoErrors();
        $this->post(route('admin.certificate-templates.store'), [
            'name'=>'Course completion', 'certificate_type_id'=>CertificateType::where('name', 'Completion')->sole()->id,
            'heading'=>'Completion Certificate', 'body'=>'Awarded to {learner} for {course}.',
            'issuer'=>'LearnCambodia', 'accent'=>'#986310', 'orientation'=>'landscape', 'courses'=>[$course->id],
        ])->assertSessionHasNoErrors();
        $template = CertificateTemplate::where('name', 'Course completion')->sole();
        $this->get(route('admin.certificate-templates.edit', $template))->assertOk()->assertSee('Assigned courses');
        $this->get(route('admin.certificates.index'))->assertOk()->assertSee($learner->name);
        $issue = route('admin.certificates.issue', $enrollment);
        $this->post($issue, ['template_id'=>$template->id])->assertUnprocessable();

        $this->actingAs($learner)->get(route('learning.exam.show', $course->slug))->assertOk()->assertSee($exam->title);
        $this->get(route('account.enrollments.show', $enrollment).'?view=curriculum')->assertOk()->assertSee('Start exam');
        $this->get($resource)->assertForbidden();
        $this->post(route('account.exam-attempts.start', [$enrollment,$exam]))->assertRedirect();
        $attempt = ExamAttempt::sole();
        $screen = route('account.exam-attempts.show', [$enrollment,$attempt]);
        $this->get($screen)->assertOk()->assertSee('Choose the example')->assertDontSee('Correct answer');
        $this->get($resource)->assertDownload('guide.pdf');
        $this->actingAs($other)->get($screen)->assertNotFound();
        $this->get($resource)->assertForbidden();
        $this->actingAs($learner)->post(route('account.exam-attempts.submit', [$enrollment,$attempt]), ['answers'=>['a', 'true', '  CAMBODIA  ']])->assertRedirect($screen);
        $this->get($screen)->assertSee('100% scored')->assertSee('Milestone earned: Exam passed');
        $this->get($resource)->assertForbidden();
        $this->post(route('account.exam-attempts.start', [$enrollment,$exam]))->assertConflict();

        $enrollment->lessonProgress()->create(['lesson_id'=>$course->lessons()->sole()->id,'completed_at'=>now()]);
        $this->actingAs($admin)->post($issue, ['template_id'=>$template->id])->assertRedirect();
        $this->post($issue, ['template_id'=>$template->id])->assertRedirect();
        $certificate = IssuedCertificate::query()
            ->where('course_enrollment_id', $enrollment->id)
            ->where('certificate_template_id', $template->id)
            ->sole();
        $url = route('certificates.show', $certificate->code);
        $this->actingAs($learner)->get($url)->assertOk()->assertSee('Completion Certificate')->assertSee($learner->name);
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->actingAs($admin)->patch(route('admin.certificates.revoke', $certificate))->assertRedirect();
        $this->actingAs($learner)->get($url)->assertNotFound();
    }

    public function test_certificate_design_upload_is_private_and_issued_design_is_frozen(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'superadmin']);
        $learner = User::factory()->create();
        $other = User::factory()->create();
        $course = $this->course($admin, 'certificate-design');
        $course->update(['status' => 'published', 'published_at' => now()->subMinute()]);
        $enrollment = $course->enrollments()->create(['student_id' => $learner->id, 'status' => 'approved']);
        $enrollment->lessonProgress()->create(['lesson_id' => $course->lessons()->sole()->id, 'completed_at' => now()]);
        $type = CertificateType::create(['name' => 'Completion']);
        $artwork = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+rco0AAAAASUVORK5CYII=');
        $settings = [
            'name' => 'A4 course template', 'certificate_type_id' => $type->id,
            'heading' => 'Certificate of Achievement', 'body' => 'Awarded to {learner} for {course}.',
            'issuer' => 'LearnCambodia', 'orientation' => 'portrait', 'accent' => '#795622',
            'design' => ['font' => 'sans', 'ink' => '#173253', 'frame' => '0',
                'fields' => ['heading' => ['x' => 49, 'y' => 24.5, 'size' => 4.9]]],
            'courses' => [$course->id],
        ];
        $this->actingAs($admin)->postJson(route('admin.certificate-templates.store'), $settings + [
            'background' => UploadedFile::fake()->createWithContent('artwork.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        ])->assertUnprocessable()->assertJsonValidationErrors('background');
        $this->post(route('admin.certificate-templates.store'), $settings + [
            'background' => UploadedFile::fake()->createWithContent('portrait.png', $artwork),
        ])->assertSessionHasNoErrors();
        $template = CertificateTemplate::where('name', 'A4 course template')->sole();
        $templateBackground = route('admin.certificate-templates.background', $template);
        $savedPath = $template->design['background'];
        Storage::disk('local')->assertExists($savedPath);
        $this->get($templateBackground)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('admin.certificate-templates.edit', $template))
            ->assertOk()->assertSee('A4 certificate preview')->assertSee('Drag &amp; drop or upload', false)
            ->assertSee('data-orientation="portrait"', false)->assertSee($templateBackground);
        $this->post(route('admin.certificates.issue', $enrollment), ['template_id' => $template->id])->assertRedirect();
        $certificate = IssuedCertificate::sole();

        $settings['design']['fields']['heading']['y'] = 60;
        $this->patch(route('admin.certificate-templates.update', $template), $settings + ['remove_background' => '1'])
            ->assertSessionHasNoErrors();
        $this->get($templateBackground)->assertNotFound();
        $this->assertNull($template->fresh()->design['background']);
        $this->assertEquals(24.5, $certificate->fresh()->snapshot['design']['fields']['heading']['y']);

        $issuedBackground = route('certificates.background', $certificate->code);
        $issued = route('certificates.show', $certificate->code);
        $this->actingAs($learner)->get($issued)->assertOk()->assertSee($issuedBackground)
            ->assertSee('data-orientation="portrait"', false)->assertSee('data-frame="off"', false)
            ->assertSee('Certificate of Achievement')->assertSee($learner->name);
        $this->get($issuedBackground)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($templateBackground)->assertForbidden();
        $this->actingAs($other)->get($issuedBackground)->assertNotFound();
        $this->actingAs($admin)->patch(route('admin.certificates.revoke', $certificate))->assertRedirect();
        $this->actingAs($learner)->get($issuedBackground)->assertNotFound();
    }

    public function test_certificate_can_be_verified_by_a_guest_but_only_the_verification_record_is_public(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin']);
        $learner = User::factory()->create();
        $course = $this->course($admin, 'public-verification');
        $enrollment = $course->enrollments()->create(['student_id' => $learner->id, 'status' => 'approved']);
        $type = CertificateType::create(['name' => 'Completion']);
        $template = CertificateTemplate::create([
            'certificate_type_id' => $type->id, 'name' => 'Completion', 'heading' => 'Course certificate',
            'issuer' => 'LearnCambodia', 'body' => 'Private certificate wording.', 'accent' => '#123456',
            'orientation' => 'landscape',
        ]);
        $certificate = IssuedCertificate::create([
            'course_enrollment_id' => $enrollment->id, 'certificate_template_id' => $template->id,
            'issued_by' => $admin->id, 'code' => (string) \Illuminate\Support\Str::uuid(),
            'snapshot' => $template->only('heading', 'body', 'issuer', 'accent', 'orientation')
                + ['learner' => $learner->name, 'course' => $course->title, 'type' => 'Completion'],
        ]);
        $url = route('certificates.verify');
        $lookup = route('certificates.verify', ['code' => $certificate->code]);

        $this->get($url)->assertOk()->assertSee('Upload QR image')->assertSee('Scan with camera')
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()');
        $this->get($lookup)->assertOk()->assertSee('Certificate verified')
            ->assertSee($learner->name)->assertSee($course->title)->assertSee($certificate->code)
            ->assertDontSee($learner->email)->assertDontSee($template->body)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->get(route('certificates.verify', ['code' => $lookup]))->assertOk()->assertSee('Certificate verified');
        $this->get(route('certificates.verify', ['code' => strtoupper($certificate->code)]))->assertSee('Certificate verified');
        $this->get(route('certificates.verify', ['code' => 'https://example.test/verify-certificate?code='.$certificate->code]))
            ->assertSee('Invalid certificate ID or link')->assertDontSee($learner->name);
        $this->get($url.'?code[]=wrong')->assertOk()->assertSee('Invalid certificate ID or link');
        $this->get(route('certificates.verify', ['code' => (string) \Illuminate\Support\Str::uuid()]))
            ->assertOk()->assertSee('Certificate not found');
        $this->get(route('certificates.show', $certificate->code))->assertRedirect(route('login'));
        $this->get(route('certificates.background', $certificate->code))->assertRedirect(route('login'));

        $course->update(['status' => 'published', 'published_at' => now()->subMinute()]);
        $this->actingAs($learner)->get(route('certificates.show', $certificate->code))->assertOk()
            ->assertSee('data-certificate-qr="'.e($lookup).'"', false);
        $this->actingAs($admin)->get(route('admin.certificate-templates.edit', $template))->assertOk()
            ->assertSee('Verification QR code')->assertSee('data-certificate-qr="'.e($url).'"', false);
        $this->patch(route('admin.certificates.revoke', $certificate))->assertRedirect();
        $this->app['auth']->guard()->logout();
        $this->get($lookup)->assertOk()->assertSee('Certificate revoked')
            ->assertDontSee($learner->name)->assertDontSee($course->title);
    }

    private function course(User $author, string $slug): Course
    {
        $this->seed(CategorySeeder::class);
        $course = Course::create([
            'slug'=>$slug, 'title'=>'Assessment Course '.$slug, 'summary'=>'Course summary',
            'description'=>'Course description', 'category_id'=>Category::where('code', 'TEYL')->valueOrFail('id'),
            'created_by'=>$author->id, 'status'=>'draft',
        ]);
        $course->modules()->create(['title'=>'Module'])->lessons()->create([
            'title'=>'Lesson', 'content'=>'Lesson text', 'duration_minutes'=>10,
        ]);

        return $course;
    }
}
