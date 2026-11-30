@extends('layouts.public')
@unless(isset($attempt))
    @include('partials.assessment-social-image')
@endunless
@php
    $isPlacement = str_starts_with($exam->starter_key ?? '', 'placement-');
@endphp
    @php
        $isQuiz = ($attempt->snapshot['kind'] ?? $exam->kind) === 'quiz';
    @endphp
@section('title', $attempt->snapshot['title'] ?? $exam->title)
@section('public_robots', 'noindex,nofollow')
@section('study_catalog', $isQuiz ? 'assessments.quizzes' : 'assessments.exams')

@push('public_styles')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite('resources/js/workspace.ts')
    <link rel="stylesheet" href="{{ asset('css/specialized-exam.css') }}?v=4">
    @if(isset($attempt) && $attempt->submitted_at)
        <link rel="stylesheet" href="{{ asset('css/assessment-results.css') }}?v=2">
    @endif
@endpush

@if($exam->published && !$exam->trashed() && (!$isPlacement || !isset($attempt)))
    @section('learning-share')
        <x-public-share :url="route('specialized-exams.show', ['exam' => $exam])" :title="$exam->title" class="public-share--toolbar" />
    @endsection
@endif

@section('content')
<div class="specialized-exam{{ !isset($attempt) ? ' specialized-exam--detail' : '' }}">
    <div data-learning-reader class="specialized-exam-shell{{ isset($attempt) && $attempt->submitted_at ? ' specialized-exam-shell--result' : '' }}">
@include('partials.learning-reader-toolbar')

        @if(isset($attempt))<h1>{{ $attempt->snapshot['title'] ?? $exam->title }}</h1>@endif
    @if(session('status'))
            <p class="specialized-exam-status" role="status">{{ session('status') }}</p>
        @endif
        @if($errors->any())
            <ul class="specialized-exam-status" role="alert">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif

        @if(!isset($attempt))
            @php
                $showsPracticeDetails = in_array($exam->starter_key, ['asean-100-khmer-civil-service-practice-2026', 'asean-100-en-civil-service-practice-2026', 'asean-100-zh-civil-service-practice-2026', 'cambodian-constitution-practice-100-km-2026', 'cambodian-constitution-practice-100-en-2026', 'cambodian-constitution-practice-100-zh-2026'], true);
            @endphp
            @php
                $detailLinks = ['specialized-overview' => __('detail.assessment_details')];
                if ($showsPracticeDetails && $exam->instructions_html) $detailLinks['specialized-exam-resource-title'] = __('specialized_exam.instructions');
                if ($history->isNotEmpty()) $detailLinks['specialized-history'] = __('specialized_exam.history');
                $detailLinks['assessment-faq'] = __('pages.faq');
            @endphp
            <x-public-detail-layout :title="$exam->title" :entry="$exam" :icon="null" :label="__($isQuiz ? 'detail.quiz' : 'detail.exam')" :catalog-url="route($isQuiz ? 'assessments.quizzes' : 'assessments.exams')" :links="$detailLinks">
                <x-slot:meta>
                    <li>{{ __('specialized_exam.questions', ['count' => count($exam->questions ?? [])]) }}</li>
                    <li>{{ \App\Support\LearningDuration::format($exam->time_limit) }}</li>
                    @if($isQuiz || $showsPracticeDetails)<li>{{ trans_choice('detail.attempts', $exam->attempt_limit) }}</li>@endif
                    @if(!$isPlacement)<li>{{ __('detail.passing_score', ['score' => $exam->passing_percent]) }}</li>@endif
                </x-slot:meta>
                <x-slot:rail>
                    <h2 class="text-xl font-bold text-white">{{ __('frontend.start_learning') }}</h2>
                    @if($active)
                        <a class="specialized-exam-action" href="{{ route($active->resultRoute(), $active) }}">{{ __($isQuiz ? 'specialized_exam.quiz_resume' : 'specialized_exam.resume') }}</a>
                    @elseif($history->count() < $exam->attempt_limit)
                        <form method="post" action="{{ route('specialized-exams.start', $exam) }}">
                            @csrf
                            <button class="specialized-exam-action">{{ __($isQuiz ? 'specialized_exam.quiz_start' : 'specialized_exam.start') }}</button>
                        </form>
                    @else
                        <p>{{ __('specialized_exam.limit') }}</p>
                    @endif

                    <section class="lc-store-includes" aria-labelledby="learning-includes-title">
            <h3 id="learning-includes-title">{{ __($isQuiz ? 'detail.quiz_includes' : 'detail.exam_includes') }}</h3>
            <ul>
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>{{ trans_choice('detail.question_count', count($exam->questions ?? [])) }}</li>
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>{{ \App\Support\LearningDuration::format($exam->time_limit) }}</li>
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>{{ trans_choice('detail.attempts', $exam->attempt_limit) }}</li>
                @unless($isPlacement)<li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>{{ __('detail.passing_score', ['score' => $exam->passing_percent]) }}</li>@endunless
            </ul>
        </section>
        <x-learning-detail-language :record="$exam" :kind="$isQuiz ? 'quiz' : 'exam'" />
    </x-slot:rail>
    <x-slot:sidebar>
        <section class="lc-support-section" data-support="getting-started">
            <h3>{{ __('pages.study_process') }}</h3>
            <ul class="lc-premium-checklist">
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg><span>{{ __('detail.review_assessment_limits') }}</span></li>
                
            </ul>
        </section>
        <section class="lc-support-section" data-support="explore">
            <h3>{{ __('pages.explore_related') }}</h3>
            <a class="lc-support-link" href="{{ route($isQuiz ? 'assessments.quizzes' : 'assessments.exams') }}">{{ __($isQuiz ? 'detail.browse_quizzes' : 'detail.browse_exams') }}</a>
        </section>
        <section class="lc-support-section" data-support="readiness">
            <h3>{{ __('pages.course_requirements') }}</h3>
            <ul class="lc-premium-checklist">
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg><span>{{ \App\Support\LearningDuration::format($exam->time_limit) }}</span></li>
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg><span>{{ trans_choice('detail.attempts', $exam->attempt_limit) }}</span></li>
            </ul>
        </section>
    </x-slot:sidebar>
                <section data-main-section="overview" id="specialized-overview" class="specialized-exam-card specialized-exam-overview">
                    <h2>{{ __('detail.assessment_details') }}</h2>
                    @if($isPlacement)
                    <p>Answer 18 screening questions, then write a response for instructor review. Set aside about 30 minutes for writing within the overall timer.</p>
                @elseif($showsPracticeDetails)
                    <p>{{ $exam->public_requirement }}</p>
                @else
                    <p>{{ __($isQuiz ? 'specialized_exam.quiz_intro' : 'specialized_exam.intro') }}</p>
                @endif

                </section>
                @if(!$isPlacement && filled($exam->public_requirement) && !$showsPracticeDetails)
                    <x-learning-detail-metadata :record="$exam" :kind="$isQuiz ? 'quiz' : 'exam'" />
                @endif
                @if($showsPracticeDetails && $exam->instructions_html)
                    <aside data-main-section="instructions" class="specialized-exam-card specialized-exam-resources" aria-labelledby="specialized-exam-resource-title">
                        <details open>
                            <summary id="specialized-exam-resource-title">{{ __('specialized_exam.instructions') }}</summary>
                            <div class="specialized-exam-resource-content">
                                <x-lesson-content :lesson="(object) ['content_html' => $exam->instructions_html, 'content' => '']" />
                            </div>
                        </details>
                    </aside>
                @endif

            @if($history->isNotEmpty())
                <section data-main-section="history" id="specialized-history" class="specialized-exam-card">
                    <h2>{{ __('specialized_exam.history') }}</h2>
                    <ul>
                        @foreach($history as $previous)
                            <li><a href="{{ route($previous->resultRoute(), $previous) }}">{{ __('specialized_exam.attempt', ['number' => $history->count() - $loop->index]) }}</a>
                                · {{ $previous->submitted_at ? __($isQuiz ? 'specialized_exam.quiz_submitted' : 'specialized_exam.submitted') : ($previous->expires_at->isFuture() ? __('specialized_exam.in_progress') : __('specialized_exam.expired')) }}</li>
                        @endforeach
                    </ul>
                </section>
            @endif

                <x-learning-assessment-faq :exam="$exam" :show-attempts="!$isPlacement" />
            </x-public-detail-layout>
            @if(!$isPlacement)
                <x-related-assessment-grid :items="$relatedAssessments ?? collect()" :is-quiz="$isQuiz" />
            @endif
        @elseif($attempt->submitted_at)
            <x-assessment-result-layout :attempt="$attempt">
                <h3 class="assessment-result-heading">{{ __($isQuiz ? 'specialized_exam.quiz_submitted' : 'specialized_exam.submitted') }}</h3>
                @if($isPlacement)
                @include('placement.result')
            @elseif($attempt->score !== null)
                    <p><strong class="assessment-result-score">{{ $attempt->score }}%</strong> · {{ __($attempt->passed ? 'specialized_exam.passed' : 'specialized_exam.below_pass') }}</p>
                    <p>{{ __('detail.passing_score', ['score' => $attempt->snapshot['passing_percent']]) }}</p>
                @else
                    <p>{{ __(collect($attempt->snapshot['questions'])->contains(\App\Support\AssessmentQuestions::manual(...))
                        ? 'specialized_exam.awaiting_grade' : 'specialized_exam.recorded') }}</p>
                @endif
                @if(!$isPlacement && $owned && $student && $attempt->passed)
                    <x-certificate-award :certificate="$certificate" :claim="route('account.certificates.claim-assessment', $attempt)" />
                @endif
                @if($isQuiz)
                    <p class="specialized-exam-status">{{ __($owned ? 'specialized_exam.quiz_account_saved' : 'specialized_exam.quiz_browser_saved') }}</p>
                @elseif($owned)
                    <p class="specialized-exam-status">{{ __('specialized_exam.account_saved') }}</p>
                @else
                    @php
                        $next = route($attempt->resultRoute(), ['attempt' => $attempt, 'lang' => app()->getLocale()], absolute: false);
                    @endphp
                    <section class="specialized-exam-card">
                        <h3 class="assessment-result-heading">{{ __('specialized_exam.save_heading') }}</h3>
                        <p>{{ __('specialized_exam.saved_browser') }}</p>
                        @if($student)
                            <form method="post" action="{{ route('specialized-exams.attempts.claim', $attempt) }}">
                                @csrf
                                <button class="specialized-exam-action">{{ __('specialized_exam.save_account') }}</button>
                            </form>
                        @else
                            @guest
                                <div class="specialized-exam-actions">
                                    <a class="specialized-exam-action" href="{{ route('register', ['next' => $next]) }}">{{ __('specialized_exam.register') }}</a>
                                    <a class="specialized-exam-action specialized-exam-secondary" href="{{ route('login', ['next' => $next]) }}">{{ __('specialized_exam.login') }}</a>
                                </div>
                            @endguest
                            @if($attempt->guest_email)
                                <p>{{ __('specialized_exam.email_saved') }}</p>
                            @endif
                            <form class="specialized-exam-email" method="post" action="{{ route('specialized-exams.attempts.email', $attempt) }}">
                                @csrf
                                <label for="specialized-email">{{ __('specialized_exam.email') }}</label>
                                <p id="specialized-email-help">{{ __('specialized_exam.email_help') }}</p>
                                <input id="specialized-email" type="email" name="email" maxlength="255" autocomplete="email" required aria-describedby="specialized-email-help">
                                <button class="specialized-exam-action specialized-exam-secondary">{{ __('specialized_exam.save_email') }}</button>
                            </form>
                        @endif
                    </section>
                @endif
            </x-assessment-result-layout>
        @if(($owned || \App\Support\SpecializedExamAttempts::ownsBrowser(request(), $attempt)) && in_array($exam->starter_key, ['asean-100-khmer-civil-service-practice-2026', 'asean-100-en-civil-service-practice-2026', 'asean-100-zh-civil-service-practice-2026', 'cambodian-constitution-practice-100-km-2026', 'cambodian-constitution-practice-100-en-2026', 'cambodian-constitution-practice-100-zh-2026'], true))
            @include('partials.learning-answer-review')
        @endif
        @elseif(!$attempt->expires_at->isFuture())
            <p class="specialized-exam-status">{{ __('specialized_exam.expired') }}</p>
        @else
            <div class="specialized-exam-timer">
                {{ __('specialized_exam.remaining') }}
                <output data-exam-countdown data-expires="{{ $attempt->expires_at->getTimestamp() }}" class="tabular-nums"></output>
                <noscript>{{ $attempt->expires_at->timezone('Asia/Phnom_Penh')->format('H:i T') }}</noscript>
            </div>
            @if($attempt->snapshot['instructions_html'])
                <section class="specialized-exam-card">
                    <h2>{{ __('specialized_exam.instructions') }}</h2>
                    <x-lesson-content :lesson="(object) ['content_html' => $attempt->snapshot['instructions_html'], 'content' => '']" />
                </section>
            @endif
            @php
                $aiListeningMedia = \App\Support\AssessmentQuestions::aiListeningMedia($attempt->snapshot['questions']);
            @endphp
            @if($aiListeningMedia !== [] && !str_contains(strtolower(strip_tags($attempt->snapshot['instructions_html'] ?? '')), 'synthesized audio'))
                <p class="mb-3 text-sm text-slate-600 dark:text-slate-300">Some listening recordings use synthetic narration.</p>
            @endif
            <form data-exam-attempt class="specialized-exam-questions" method="post" enctype="multipart/form-data"
                action="{{ route('specialized-exams.attempts.submit', $attempt) }}"
                data-feedback-url="{{ route('specialized-exams.attempts.feedback', $attempt) }}">
                @csrf
                @if($attempt->snapshot['gamified'])
                    <label><span data-exam-progress></span>
                        <progress data-exam-meter value="0" max="{{ count($attempt->snapshot['questions']) }}"></progress>
                    </label>
                @endif
                @foreach($attempt->snapshot['questions'] as $index => $question)
                    <div class="specialized-exam-question">
                        @include('workspace.student.assessment-question')
                    </div>
                @endforeach
                <button type="submit" class="specialized-exam-action">{{ __($isQuiz ? 'specialized_exam.quiz_submit' : 'specialized_exam.submit') }}</button>
            </form>
        @endif
        @if(isset($attempt) && $exam->published && ($attempt->submitted_at || !$attempt->expires_at->isFuture()))
            <a class="specialized-exam-back" href="{{ $exam->publicUrl() }}">{{ __($isQuiz ? 'specialized_exam.quiz_back' : 'specialized_exam.back') }}</a>
        @endif
    </div>
</div>
@endsection
