<?php

namespace Tests\Feature;

use App\Models\CourseExam;
use App\Models\ExamType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicDetailAssessmentLandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_specialized_and_native_landings_render_without_disclosing_questions(): void
    {
        $this->withoutExceptionHandling();
        $type = ExamType::create(['kind' => 'quiz', 'name' => 'Landing QA']);
        $defaults = [
            'kind' => 'quiz', 'exam_type_id' => $type->id, 'course_id' => null,
            'published' => true, 'time_limit' => 5, 'passing_percent' => 80,
            'attempt_limit' => 1, 'shuffle' => false, 'gamified' => false,
            'guest_enabled' => false, 'live_feedback' => false,
            'questions' => [['format' => 'choice', 'prompt' => 'PRIVATE_LANDING_QA_PROMPT',
                'a' => 'PRIVATE_LANDING_QA_ANSWER', 'b' => 'Incorrect', 'correct' => 'a', 'points' => 1]],
        ];
        $specialized = CourseExam::create(['title' => 'Published specialized QA', 'viewer_mode' => 'specialized'] + $defaults);
        $native = CourseExam::create(['title' => 'Published native QA', 'viewer_mode' => 'default'] + $defaults);
        CourseExam::create(['title' => 'Unpublished QA sentinel', 'viewer_mode' => 'default'] + array_replace($defaults, ['published' => false]));
        $this->get($specialized->publicUrl())->assertRedirect(route('specialized-exams.show', ['exam' => $specialized, 'lang' => app()->getLocale()]));
        $this->get(route('specialized-exams.show', $specialized))->assertOk()
            ->assertSee('data-public-detail-layout', false)
            ->assertSee(route('specialized-exams.start', $specialized), false)
            ->assertSee($native->title)
            ->assertDontSee('PRIVATE_LANDING_QA_PROMPT')
            ->assertDontSee('PRIVATE_LANDING_QA_ANSWER')
            ->assertDontSee('Unpublished QA sentinel');
        foreach (['en', 'km', 'zh'] as $locale) {
            $this->get($native->publicUrl().'?lang='.$locale)->assertOk()
                ->assertSee(trans('detail.sign_in_quiz', [], $locale))
                ->assertSee(trans('detail.free', [], $locale))
                ->assertDontSee('PRIVATE_LANDING_QA_PROMPT')
                ->assertDontSee('PRIVATE_LANDING_QA_ANSWER');
        }
        $this->get($native->publicUrl())->assertOk()
            ->assertSee('data-public-detail-layout', false)
            ->assertSee($specialized->title)
            ->assertDontSee('PRIVATE_LANDING_QA_PROMPT')
            ->assertDontSee('PRIVATE_LANDING_QA_ANSWER')
            ->assertDontSee('Unpublished QA sentinel');
    }
}
