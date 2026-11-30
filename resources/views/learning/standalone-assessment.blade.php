@extends('layouts.public')
@include('partials.assessment-social-image')
@section('canonical', e($exam->publicUrl()))
@section('title', $exam->title)
@section('learning-reading', 'enabled')
@section('learning-share')
    <x-public-share :url="$exam->publicUrl()" :title="$exam->title" class="public-share--toolbar" />
@endsection
@section('content')
@php
    $isQuiz = $exam->kind === 'quiz';
    $label = $isQuiz ? 'quiz' : 'exam';
    $price = match($quote['model']) {
        'paid' => \App\Support\CoursePricing::formatAmount($quote['amount_minor'], $quote['currency']),
        'membership' => __('detail.membership_plan', ['plan' => $quote['plan']]),
        default => __('detail.free'),
    };
    $canStart = $quote['model'] === 'free' || ($access?->status === 'approved' && $access->matches($quote));
    $active = $history?->first(fn ($attempt) => !$attempt->submitted_at && $attempt->expires_at->isFuture());
@endphp
@section('study_catalog', $isQuiz ? 'assessments.quizzes' : 'assessments.exams')
<x-public-detail-layout :catalog-url="route($isQuiz ? 'assessments.quizzes' : 'assessments.exams')" :links="['assessment-overview' => __('detail.assessment_details'), 'assessment-faq' => __('pages.faq')]" :title="$exam->title" :entry="$exam" :icon="null" :label="__('detail.'.$label)">
    <x-slot:meta>
        @if($exam->type)<li>{{ $exam->type->name }}</li>@endif
        <li>{{ \App\Support\LearningDuration::format($exam->time_limit) }}</li>
        <li>{{ trans_choice('detail.attempts', $exam->attempt_limit) }}</li>
        <li>{{ trans_choice('detail.question_count', count($exam->questions ?? [])) }}</li>
    </x-slot:meta>
    <x-slot:rail>
        <h2 class="text-xl font-black">{{ __('frontend.start_learning') }}</h2>
        <p class="mt-3 text-sm font-bold text-[#f6cd7f]">{{ $price }}</p>
        @if(session('status'))<p class="mt-3 text-sm text-[#d1e0ef]" role="status">{{ session('status') }}</p>@endif
        @if($errors->any())<p class="mt-3 text-sm text-red-200" role="alert">{{ $errors->first() }}</p>@endif
        @guest
            @if(\App\Support\GuestAssessment::allowed($exam))
                <form method="post" action="{{ route('guest-assessments.start', $exam) }}" class="mt-5">
                    @csrf
                    <button class="w-full rounded-xl bg-[#efbe62] px-5 py-3 text-center text-xs font-black text-[#0b2f5c] hover:bg-[#ffdc91]">{{ __('detail.start_as_guest') }}</button>
                    <p class="mt-2 text-xs">{{ __('detail.guest_session_note') }}</p>
                </form>
                @if($identity = \App\Support\GuestAssessment::identity(request()))
                    @foreach(\App\Models\ExamAttempt::where('course_exam_id', $exam->id)->whereNull('student_id')->whereNull('course_enrollment_id')->where('guest_identity_hash', $identity)->latest('id')->limit(10)->get() as $past)
                        <a class="mt-2 block text-xs font-bold underline" href="{{ route('guest-assessments.show', $past) }}">Guest attempt {{ $loop->iteration }} · {{ $past->submitted_at ? 'Results' : ($past->expires_at->isFuture() ? 'Continue' : 'Expired') }}</a>
                    @endforeach
                @endif
            @endif
            <a class="mt-5 block rounded-xl bg-[#efbe62] px-5 py-3 text-center text-xs font-black text-[#0b2f5c] hover:bg-[#ffdc91]" href="{{ \App\Support\ReadingReturn::authUrl(request(), 'login') }}">{{ __($isQuiz ? 'detail.sign_in_quiz' : 'detail.sign_in_exam') }}</a>
        @elseif(auth()->user()->role === \App\Models\User::ROLE_STUDENT)
            @if($active)
                <a class="mt-5 block rounded-xl bg-[#efbe62] px-5 py-3 text-center text-xs font-black text-[#0b2f5c] hover:bg-[#ffdc91]" href="{{ route($active->resultRoute(), $active) }}">{{ __($isQuiz ? 'detail.continue_quiz' : 'detail.continue_exam') }}</a>
            @elseif($canStart && $history->count() < $exam->attempt_limit)
                <form method="post" action="{{ route('account.assessment-attempts.start', $exam) }}" class="mt-5">
                    @csrf
                    <button class="w-full rounded-xl bg-[#efbe62] px-5 py-3 text-center text-xs font-black text-[#0b2f5c] hover:bg-[#ffdc91]">{{ __($isQuiz ? 'detail.start_quiz' : 'detail.start_exam') }}</button>
                </form>
            @elseif($canStart)
                <p class="mt-4 text-sm leading-6 text-[#d1e0ef]">All available attempts have been used.</p>
            @elseif($access?->status === 'pending' && $access->matches($quote))
                <p class="mt-4 text-sm leading-6 text-[#d1e0ef]">Access request pending administrator verification.</p>
            @else
                <form method="post" action="{{ route('account.assessment-access.request', $exam) }}" class="mt-4">
                    @csrf
                    <input type="hidden" name="pricing_quote" value="{{ json_encode($quote, JSON_THROW_ON_ERROR) }}">
                    <p class="text-sm leading-6 text-[#d1e0ef]">An administrator verifies {{ $quote['model'] === 'paid' ? 'payment' : 'membership' }} before granting access.</p>
                    <button class="mt-4 w-full rounded-xl bg-[#efbe62] px-5 py-3 text-center text-xs font-black text-[#0b2f5c] hover:bg-[#ffdc91]">Request access</button>
                </form>
            @endif
        @else
            <p class="mt-4 text-sm leading-6 text-[#d1e0ef]">Students take assessments from their learner accounts.</p>
        @endguest

        <section class="lc-store-includes" aria-labelledby="learning-includes-title">
            <h3 id="learning-includes-title">{{ __($isQuiz ? 'detail.quiz_includes' : 'detail.exam_includes') }}</h3>
            <ul>
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>{{ trans_choice('detail.question_count', count($exam->questions ?? [])) }}</li>
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>{{ \App\Support\LearningDuration::format($exam->time_limit) }}</li>
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>{{ trans_choice('detail.attempts', $exam->attempt_limit) }}</li>
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>{{ __('detail.passing_score', ['score' => $exam->passing_percent]) }}</li>
            </ul>
        </section>
        <x-learning-detail-language :record="$exam" :kind="$isQuiz ? 'quiz' : 'exam'" />
    </x-slot:rail>
    <x-slot:sidebar>
        <section class="lc-support-section" data-support="getting-started">
            <h3>{{ __('pages.study_process') }}</h3>
            <ul class="lc-premium-checklist">
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg><span>{{ __('detail.review_assessment_limits') }}</span></li>
                <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg><span>{{ __('detail.assessment_getting_started') }}</span></li>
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

    <div class="lc-detail-main-group min-w-0">
        <section data-main-section="overview" id="assessment-overview" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-[#152e50]">
            <h2 class="text-xl font-black text-[#12355e] dark:text-white">{{ __('detail.assessment_details') }}</h2>
            <p class="mt-3 text-sm leading-6 text-slate-700 dark:text-slate-200">{{ __('detail.passing_score', ['score' => $exam->passing_percent]) }}</p>
        </section>
        <x-learning-detail-metadata :record="$exam" :kind="$label" />
        @if($history?->isNotEmpty())
            <section data-main-section="history" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-[#152e50]">
                <h2 class="text-xl font-black text-[#12355e] dark:text-white">Your attempts</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach($history as $past)
                        <li><a class="font-bold underline" href="{{ route($past->resultRoute(), $past) }}">Attempt {{ $history->count() - $loop->index }}</a>
                            · {{ $past->submitted_at ? ($past->score === null ? 'Submitted' : $past->score.'%') : ($past->expires_at->isFuture() ? 'In progress' : 'Expired') }}</li>
                    @endforeach
                </ul>
            </section>
        @endif
        <x-learning-assessment-faq :exam="$exam" />
    </div>
</x-public-detail-layout>
<x-related-assessment-grid :items="$relatedAssessments ?? collect()" :is-quiz="$isQuiz" />
@endsection
