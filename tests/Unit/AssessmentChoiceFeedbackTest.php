<?php

namespace Tests\Unit;

use App\Support\AssessmentQuestions;
use PHPUnit\Framework\TestCase;

final class AssessmentChoiceFeedbackTest extends TestCase
{
    private function question(): array
    {
        return [
            'format' => 'choice', 'prompt' => 'Question', 'a' => 'First', 'b' => 'Second',
            'c' => 'Third', 'd' => 'Fourth', 'correct' => 'd', 'points' => 1,
            'feedback_a' => 'Reason A', 'feedback_b' => 'Reason B', 'feedback_c' => 'Reason C',
            'feedback_d' => 'Reason D', 'feedback_reference' => 'Reference',
        ];
    }

    public function test_wrong_choice_returns_only_selected_and_correct_explanations(): void
    {
        $review = AssessmentQuestions::choiceFeedback($this->question(), 'b');
        $this->assertSame('B. Second', $review['selected_answer']);
        $this->assertSame('Reason B', $review['selected_feedback']);
        $this->assertSame('D. Fourth', $review['correct_answer']);
        $this->assertSame('Reason D', $review['correct_feedback']);
        $this->assertSame('Reference', $review['reference']);
        $this->assertNotContains('Reason A', $review);
        $this->assertNotContains('Reason C', $review);
    }

    public function test_correct_and_unanswered_are_not_treated_as_wrong_distractors(): void
    {
        $correct = AssessmentQuestions::choiceFeedback($this->question(), 'd');
        $this->assertSame('d', $correct['selected_key']);
        $this->assertNull($correct['selected_feedback']);
        $unanswered = AssessmentQuestions::choiceFeedback($this->question(), '');
        $this->assertNull($unanswered['selected_answer']);
        $this->assertNull($unanswered['selected_feedback']);
        $this->assertSame('d', $unanswered['correct_key']);
    }

    public function test_legacy_questions_and_non_choice_formats_remain_compatible(): void
    {
        $legacy = array_diff_key($this->question(), array_flip([
            'feedback_a', 'feedback_b', 'feedback_c', 'feedback_d', 'feedback_reference',
        ]));
        $this->assertFalse(AssessmentQuestions::hasChoiceFeedback($legacy));
        $this->assertNull(AssessmentQuestions::choiceFeedback($legacy, 'c'));
        $this->assertTrue(AssessmentQuestions::hasChoiceFeedback($this->question()));
        $this->assertNull(AssessmentQuestions::choiceFeedback(['format' => 'writing'], 'anything'));
        $this->assertNull(AssessmentQuestions::choiceFeedback(['format' => 'choice', 'correct' => 'x'], 'a'));
    }

    public function test_validation_does_not_keep_feedback_for_removed_options(): void
    {
        $question = $this->question();
        $question['c'] = '';
        $validated = AssessmentQuestions::validate([$question])[0];
        $this->assertArrayNotHasKey('feedback_c', $validated);
        $this->assertSame('Reason D', $validated['feedback_d']);
        $this->assertSame('Reference', $validated['feedback_reference']);
    }
}
