@props(['exam', 'showAttempts' => true])
@php
    $items = [
        [__('detail.faq_question_count'), trans_choice('detail.question_count', count($exam->questions ?? []))],
        [__('detail.faq_time_limit'), \App\Support\LearningDuration::format($exam->time_limit)],
    ];
    if ($showAttempts) {
        $items[] = [__('detail.faq_attempt_limit'), trans_choice('detail.attempts', $exam->attempt_limit)];
    }
@endphp
<section data-main-section="faq" id="assessment-faq">
    <h2>{{ __('pages.faq') }}</h2>
    @foreach($items as [$question, $answer])
        <details class="lc-detail-faq">
            <summary><span class="lc-faq-number" data-faq-number>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><span class="lc-faq-question">{{ $question }}</span><x-workspace-icon name="chevron-down" class="lc-faq-chevron h-4 w-4" aria-hidden="true"/></summary>
            <p>{{ $answer }}</p>
        </details>
    @endforeach
</section>
