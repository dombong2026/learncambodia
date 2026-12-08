@props(['attempt'])

@php
    $statuses = [];
    $counts = array_fill_keys(['correct', 'incorrect', 'unanswered', 'pending', 'partial', 'unscored'], 0);
    $mistakeStatuses = ['incorrect', 'unanswered', 'partial'];
    foreach ($attempt->snapshot['questions'] as $index => $question) {
        $status = \App\Support\AssessmentQuestions::reviewStatus(
            $question, (string) ($attempt->answers[$index] ?? ''), $attempt->grading[$index] ?? null,
        );
        $statuses[$index] = $status;
        $counts[$status]++;
    }
    // Reveal keys only after submission of an explicitly live-feedback quiz.
    // Existing caller authorization and the separate guest policy are unchanged.
    $canRevise = (bool) $attempt->submitted_at
        && ($attempt->snapshot['kind'] ?? 'exam') === 'quiz'
        && ($attempt->snapshot['live_feedback'] ?? false);
    $revisionFormats = ['choice', 'reading', 'boolean', 'order', 'short', 'fill'];
    $revisionIndices = [];
    if ($canRevise) {
        foreach ($attempt->snapshot['questions'] as $index => $question) {
            if (in_array($statuses[$index], ['incorrect', 'unanswered'], true)
                && in_array($question['format'] ?? 'choice', $revisionFormats, true)
                && filled($question['correct'] ?? null)) {
                $revisionIndices[] = $index;
            }
        }
    }
    $reviewingRevision = $canRevise && request()->query('review') === 'revision';
    $reviewingMistakes = request()->query('review') === 'mistakes';
    $next = \App\Support\AssessmentCatalog::nextPractice($attempt, request()->user());
@endphp

<div class="assessment-result">
    <div class="assessment-result-grid">
        <aside class="assessment-result-summary" aria-labelledby="assessment-completed-title">
            <h2 id="assessment-completed-title" class="assessment-result-status">
                <x-workspace-icon name="badge-check" class="h-5 w-5" />
                {{ __('specialized_exam.completed') }}
            </h2>
            <dl class="assessment-review-stats">
                @foreach($counts as $status => $count)
                    @continue($count === 0 && in_array($status, ['partial', 'unscored'], true))
                    <div data-review-count="{{ $status }}">
                        <dt>{{ __('specialized_exam.review_'.$status) }}</dt>
                        <dd>{{ $count }}</dd>
                    </div>
                @endforeach
            </dl>
            {{ $slot }}
            <section class="assessment-result-next" aria-labelledby="assessment-next-title">
                <h3 id="assessment-next-title">{{ __('specialized_exam.next_activity') }}</h3>
                <a href="{{ $next?->publicUrl() ?? route('assessments.quizzes') }}">
                    <x-workspace-icon name="study-quiz" class="h-5 w-5" />
                    <span>{{ $next?->title ?? __('specialized_exam.browse_quizzes') }}</span>
                </a>
            </section>
        </aside>
        <section class="assessment-result-questions" aria-labelledby="assessment-questionnaire-title">
            <h2 id="assessment-questionnaire-title">{{ __('specialized_exam.questionnaire') }}</h2>
            <div class="assessment-review-tabs">
                <a href="{{ request()->fullUrlWithoutQuery('review') }}#assessment-questionnaire-title" @if(!$reviewingMistakes && !$reviewingRevision) aria-current="true" @endif>{{ __('specialized_exam.all_questions') }}</a>
                <a href="{{ request()->fullUrlWithQuery(['review' => 'mistakes']) }}#assessment-questionnaire-title" @if($reviewingMistakes) aria-current="true" @endif>{{ __('specialized_exam.review_mistakes') }} ({{ $counts['incorrect'] + $counts['unanswered'] + $counts['partial'] }})</a>
                @if($canRevise)
                    <a href="{{ request()->fullUrlWithQuery(['review' => 'revision']) }}#assessment-questionnaire-title" @if($reviewingRevision) aria-current="true" @endif>{{ __('assessment_experience.revision') }} ({{ count($revisionIndices) }})</a>
                @endif
            </div>
            @if($reviewingMistakes && !$counts['incorrect'] && !$counts['unanswered'] && !$counts['partial'])
                <p>{{ __('specialized_exam.no_mistakes') }}</p>
            @endif
            @if($reviewingRevision)
                <p class="assessment-result-response">{{ __('assessment_experience.revision_help') }}</p>
                @if($revisionIndices === [])<p>{{ __('assessment_experience.no_revision') }}</p>@endif
            @endif
            <ol>
                @foreach($attempt->snapshot['questions'] as $index => $question)
                    @continue($reviewingMistakes && !in_array($statuses[$index], $mistakeStatuses, true))
                    @continue($reviewingRevision && !in_array($index, $revisionIndices, true))
                    @php
                        $answer = (string) ($attempt->answers[$index] ?? '');
                        $format = $question['format'] ?? 'choice';
                        $options = array_intersect_key($question, ['a' => true, 'b' => true, 'c' => true, 'd' => true]);
                        $response = blank($answer) ? __('specialized_exam.unanswered') : match($format) {
                            'speaking' => __('specialized_exam.recording_submitted'),
                            'boolean' => match($answer) {
                                'true' => __('specialized_exam.answer_yes'),
                                'false' => __('specialized_exam.answer_no'),
                                default => $answer,
                            },
                            'order' => implode(' → ', array_map(fn ($key) => $options[$key] ?? $key, explode(',', $answer))),
                            'choice', 'reading', 'listening' => $options[$answer] ?? $answer,
                            default => $answer,
                        };
                        $choiceReview = ($attempt->snapshot['live_feedback'] ?? false)
                            ? \App\Support\AssessmentQuestions::choiceFeedback($question, $answer) : null;
                        $feedback = \App\Support\AssessmentQuestions::manual($question)
                            ? ($attempt->grading[$index]['feedback'] ?? null)
                            : ($question['feedback'] ?? null);
                        $correctAnswer = null;
                        if ($canRevise && in_array($format, $revisionFormats, true) && filled($question['correct'] ?? null)) {
                            $key = $question['correct'];
                            $correctAnswer = match($format) {
                                'boolean' => __($key === 'true' ? 'specialized_exam.answer_yes' : 'specialized_exam.answer_no'),
                                'choice', 'reading' => $options[$key] ?? null,
                                'order' => implode(' → ', array_map(fn ($item) => $options[trim($item)] ?? trim($item), explode(',', $key))),
                                default => implode(' / ', array_map('trim', explode('|', $key))),
                            };
                        }
                    @endphp
                    <li class="assessment-result-question" data-review-status="{{ $statuses[$index] }}">
                        <span class="assessment-result-number" aria-hidden="true">{{ $index + 1 }}</span>
                        <div>
                            <p class="assessment-result-prompt">{{ $question['prompt'] }}</p>
                            @if($reviewingRevision)
                                @if($format === 'reading' && filled($question['passage'] ?? null))
                                    <p class="assessment-result-response">{{ $question['passage'] }}</p>
                                @endif
                                @if(in_array($format, ['choice', 'reading', 'order'], true))
                                    <ul class="assessment-revision-options">
                                        @foreach(array_filter($options, 'filled') as $option)
                                            <li>{{ $option }}</li>
                                        @endforeach
                                    </ul>
                                @elseif($format === 'boolean')
                                    <p class="assessment-result-response">{{ __('specialized_exam.answer_yes') }} / {{ __('specialized_exam.answer_no') }}</p>
                                @endif
                                <details class="assessment-revision-reveal">
                                    <summary>{{ __('assessment_experience.reveal') }}</summary>
                                    @if($choiceReview)
                                        @include('partials.assessment-choice-feedback', ['choiceReview' => $choiceReview])
                                    @else
                                        <p class="assessment-result-response"><strong>{{ __('learning_reader.correct_answer') }}</strong> {{ $correctAnswer }}</p>
                                    @endif
                                    @if(filled($feedback) && $feedback !== ($choiceReview['correct_feedback'] ?? null))
                                        <p class="assessment-result-response"><strong>{{ __('learning_reader.explanation') }}</strong> {{ $feedback }}</p>
                                    @endif
                                </details>
                            @else
                                <p class="assessment-review-outcome">{{ __('specialized_exam.review_'.$statuses[$index]) }}</p>
                                @if($choiceReview)
                                    @include('partials.assessment-choice-feedback', ['choiceReview' => $choiceReview])
                                @else
                                    <p class="assessment-result-response"><strong>{{ __('specialized_exam.your_answer') }}</strong> {{ $response }}</p>
                                    @if($correctAnswer !== null)
                                        <p class="assessment-result-response"><strong>{{ __('learning_reader.correct_answer') }}</strong> {{ $correctAnswer }}</p>
                                    @endif
                                @endif
                                @if(filled($feedback) && $feedback !== ($choiceReview['correct_feedback'] ?? null))
                                    <p class="assessment-result-response"><strong>{{ __('specialized_exam.feedback') }}</strong> {{ $feedback }}</p>
                                @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
</div>
