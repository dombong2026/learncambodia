@php($choiceReview = $choiceReview ?? null)
<div data-exam-choice-review @if(!$choiceReview) hidden @endif class="mt-3 space-y-2 break-words whitespace-pre-wrap text-sm"
    data-correct-label="{{ __('learning_reader.correct_answer') }}"
    data-selected-label="{{ __('learning_reader.your_answer') }}"
    data-incorrect-status="{{ __('learning_reader.incorrect') }}"
    data-correct-status="{{ __('learning_reader.correct') }}"
    data-unanswered-label="{{ __('learning_reader.unanswered') }}">
    <p data-exam-review-selected @if(!$choiceReview) hidden @endif class="{{ $choiceReview && $choiceReview['selected_key'] && $choiceReview['selected_key'] !== $choiceReview['correct_key'] ? 'text-red-700 dark:text-red-300' : '' }}">
        <strong>{{ __('learning_reader.your_answer') }}:</strong> <span data-exam-review-selected-answer>{{ $choiceReview['selected_answer'] ?? __('learning_reader.unanswered') }}</span>
    </p>
    <p data-exam-review-selected-feedback @if(blank($choiceReview['selected_feedback'] ?? null)) hidden @endif class="text-red-700 dark:text-red-300">{{ $choiceReview['selected_feedback'] ?? '' }}</p>
    <p class="text-green-700 dark:text-green-300"><strong>{{ __('learning_reader.correct_answer') }}:</strong> <span data-exam-review-correct-answer>{{ $choiceReview['correct_answer'] ?? '' }}</span></p>
    <p data-exam-review-correct-feedback @if(blank($choiceReview['correct_feedback'] ?? null)) hidden @endif class="text-green-700 dark:text-green-300">{{ $choiceReview['correct_feedback'] ?? '' }}</p>
    <p data-exam-review-reference @if(blank($choiceReview['reference'] ?? null)) hidden @endif><strong>{{ __('learning_reader.reference') }}:</strong> <span data-exam-review-reference-value>{{ $choiceReview['reference'] ?? '' }}</span></p>
</div>
