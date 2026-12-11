@extends('layouts.focused-learning')
@section('title', $lesson->title.' · '.$course->title)
@section('focused-layout-class', 'fl-shell-watch')
@section('focused-inline-reader-toolbar', '1')
@push('focused-scripts')
    <link rel="stylesheet" href="{{ asset('css/lesson-player-ui41.css') }}?v=3">
    <script defer src="{{ asset('js/lesson-player-ui41.js') }}?v=3"></script>
@endpush

@if($viewer['type'] === 'video')
    @push('focused-scripts')
        @vite('resources/js/focused-media.ts', is_file(public_path('build-focused-media/manifest.json')) ? 'build-focused-media' : 'build')
    @endpush
@endif

@section('content')
@php
    $done = in_array($lesson->id, $completedIds, true);
    $types = [
        'reading' => ['book-open', __('focused_learning.reading')],
        'video' => ['play', __('focused_learning.video')], 'youtube' => ['play', __('focused_learning.video')],
        'audio' => ['headphones', __('focused_learning.audio')], 'pdf' => ['file', 'PDF'],
        'document' => ['file', __('focused_learning.document')], 'quiz' => ['list-check', __('focused_learning.quiz')],
        'exam' => ['clipboard-check', __('focused_learning.assessment')],
    ];
    $scrolls = in_array($viewer['type'], ['reading', 'audio', 'document', 'quiz', 'exam'], true);
    $locale = request()->query('lang') === app()->getLocale() ? ['lang' => app()->getLocale()] : [];
    $lessonUrl = fn (array $query = []) => route('account.lessons.watch', [$enrollment, $lesson] + $query + $locale);
    $totalLessons = $course->modules->sum(fn ($module) => $module->lessons->count());
    $finished = count($completedIds);
    $percent = $totalLessons ? (int) round(100 * $finished / $totalLessons) : 0;
    $hasQuiz = isset($materials['viewers']['quiz']);
    $onQuiz = $viewerKey === 'quiz';
    $quizChecked = $onQuiz && $quizAttempt !== null;
@endphp

<div class="fl-ui41" data-lesson-player>
    <header class="fl-panel fl-ui41-header" data-player-header>
        <div class="fl-ui41-context">
            <div class="fl-ui41-meta">
                <a class="fl-back" href="{{ route('account.enrollments.show', [$enrollment, 'view' => 'curriculum'] + $locale) }}"><x-workspace-icon name="chevron-right" /><span title="{{ $course->title }}">{{ $course->title }}</span></a>
                <p class="fl-ui41-eyebrow">{{ __('focused_learning.lesson_position', ['current' => $position + 1, 'total' => $totalLessons]) }}
                    @if($lesson->duration_minutes > 0) · {{ __('focused_learning.duration', ['minutes' => $lesson->duration_minutes]) }} @endif
                </p>
                @if($done)<span class="fl-ui41-complete" role="img" aria-label="{{ __('focused_learning.lesson_completed') }}" title="{{ __('focused_learning.lesson_completed') }}"><x-workspace-icon name="check" /></span>@endif
            </div>
            <h1 title="{{ $lesson->title }}">{{ $lesson->title }}</h1>
        </div>
        <div class="fl-ui41-tools">
            <div class="fl-ui41-ring" role="progressbar" aria-label="{{ __('focused_learning.course_completion') }}"
                aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}"
                aria-valuetext="{{ __('focused_learning.progress', ['done' => $finished, 'total' => $totalLessons]) }}"
                title="{{ __('focused_learning.progress', ['done' => $finished, 'total' => $totalLessons]) }}">
                <svg viewBox="0 0 40 40" aria-hidden="true" focusable="false">
                    <circle class="fl-ui41-ring-track" cx="20" cy="20" r="17" fill="none" stroke-width="3"/>
                    @if($percent > 0)
                        <circle class="fl-ui41-ring-value" cx="20" cy="20" r="17" fill="none" stroke-width="3"
                            pathLength="100" stroke-dasharray="{{ $percent }} 100" stroke-linecap="round" transform="rotate(-90 20 20)"/>
                    @endif
                    <text x="20" y="20" dominant-baseline="central" text-anchor="middle">{{ $percent }}%</text>
                </svg>
            </div>
            <div class="fl-ui41-header-actions">
                @include('partials.learning-reader-toolbar')
                <div class="fl-ui41-controls" data-player-tools hidden>
                    <button type="button" class="fl-button fl-ui41-icon" data-outline-toggle aria-controls="course-outline" aria-expanded="true"
                        aria-label="{{ __('focused_learning.hide_outline') }}" title="{{ __('focused_learning.hide_outline') }}"
                        data-show-label="{{ __('focused_learning.show_outline') }}" data-hide-label="{{ __('focused_learning.hide_outline') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M15 4v16m3-11h1m-1 3h1m-1 3h1"/><path data-outline-open-icon d="m8 9 3 3-3 3"/><path data-outline-closed-icon d="m11 9-3 3 3 3"/></svg>
                    </button>
                    <button type="button" class="fl-button fl-ui41-icon" data-focus-toggle aria-pressed="false" aria-controls="course-outline lesson-information"
                        aria-label="{{ __('focused_learning.focus_mode') }}" title="{{ __('focused_learning.focus_mode') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path data-focus-enter-icon d="M9 3H5a2 2 0 0 0-2 2v4m12-6h4a2 2 0 0 1 2 2v4M3 15v4a2 2 0 0 0 2 2h4m12-6v4a2 2 0 0 1-2 2h-4"/><path data-focus-exit-icon d="M3 9h4a2 2 0 0 0 2-2V3m12 6h-4a2 2 0 0 1-2-2V3M9 21v-4a2 2 0 0 0-2-2H3m12 6v-4a2 2 0 0 1 2-2h4"/></svg>
                    </button>
                </div>
            </div>
        </div>
    </header>
<div class="fl-grid">
    <div class="fl-main">
        <section id="lesson-viewer" class="fl-panel fl-viewer" aria-label="{{ __('focused_learning.viewer') }}">
            <div class="fl-viewer-content{{ $scrolls ? ' fl-viewer-scroll' : '' }}"
                @if($scrolls) tabindex="0" role="region" aria-label="{{ $types[$viewer['type']][1] }}" @endif>
                @include('learning.partials.viewer')
            </div>
        </section>

        <div class="fl-lesson-heading">
            <div class="fl-viewer-bar">
                <span><x-workspace-icon :name="$types[$viewer['type']][0]" />{{ $types[$viewer['type']][1] }}</span>
                <div class="fl-viewer-actions">
                    @if($viewer['type'] === 'pdf')
                        <a class="fl-link" href="{{ route('editor-media.show', $viewer['file']) }}">{{ __('focused_learning.download_pdf') }}</a>
                    @endif
                    @if($canSavePlace)
                        <a class="fl-button" href="{{ route('account.enrollments.show', [$enrollment, 'view' => 'curriculum'] + request()->only('lang')) }}">
                            {{ __('focused_learning.pause_exit') }}
                        </a>
                    @endif
                    <a class="fl-mobile-outline fl-button" data-outline-jump href="#course-outline"><x-workspace-icon name="layers" /> {{ __('focused_learning.outline') }}</a>
                    @if(count($materials['viewers']) > 1)
                        <details class="fl-choose">
                            <summary>{{ __('focused_learning.choose') }} <x-workspace-icon name="chevron-down" /></summary>
                            <div>
                                @foreach($materials['viewers'] as $key => $material)
                                    <a href="{{ $lessonUrl(['viewer' => $key, 'tab' => $tab, 'instructor' => $instructor?->id]) }}" @if($key === $viewerKey) aria-current="true" @endif>
                                        <x-workspace-icon :name="$types[$material['type']][0]" />{{ $material['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </div>
            </div>
        </div>
        @if(session('status'))<p class="fl-notice" role="status">{{ session('status') }}</p>@endif

        <div class="fl-lesson-actions">
            @unless($onQuiz)
                <form action="{{ route('account.progress.update', [$enrollment, $lesson] + request()->only('lang')) }}" method="POST">
                    @csrf
                    <input type="hidden" name="complete" value="{{ $done ? '0' : '1' }}">
                    @if($hasQuiz && !$done)
                        <input type="hidden" name="continue_to_quiz" value="1">
                    @endif
                    <button class="fl-button {{ $done ? '' : 'fl-primary' }}" type="submit">
                        <x-workspace-icon name="check" />{{ __($done ? 'focused_learning.review' : ($hasQuiz ? 'focused_learning.complete_and_quiz' : 'focused_learning.complete')) }}
                    </button>
                </form>
            @endunless
            <nav aria-label="{{ __('focused_learning.lesson_navigation') }}">
                @if($onQuiz)
                    <a rel="prev" class="fl-button" href="{{ $lessonUrl() }}"><x-workspace-icon name="chevron-right" class="fl-ui41-prev" /> {{ __('focused_learning.back_to_lesson') }}</a>
                @elseif($previous)
                    <a rel="prev" class="fl-button" href="{{ route('account.lessons.watch', [$enrollment, $previous] + $locale) }}"><x-workspace-icon name="chevron-right" class="fl-ui41-prev" /> {{ __('focused_learning.previous') }}</a>
                @endif
                @if($hasQuiz && !$onQuiz && $done)
                    <a rel="next" class="fl-button fl-primary" href="{{ $lessonUrl(['viewer' => 'quiz']) }}">{{ __(in_array($lesson->id, $quizCompletedIds, true) ? 'focused_learning.review_quiz' : 'focused_learning.start_quiz') }} <x-workspace-icon name="chevron-right" /></a>
                @elseif($next && (!$hasQuiz || $quizChecked))
                    <a rel="next" class="fl-button" href="{{ route('account.lessons.watch', [$enrollment, $next] + $locale) }}">{{ __('focused_learning.next') }} <x-workspace-icon name="chevron-right" /></a>
                @endif
            </nav>
        </div>

        <section id="lesson-information" class="fl-panel fl-tabs" aria-label="{{ __('focused_learning.lesson_information') }}">
            <nav aria-label="{{ __('focused_learning.lesson_sections') }}">
                @foreach(['details' => ['file',__('focused_learning.details')], 'comment' => ['messages-square',__('focused_learning.comment')], 'resources' => ['paperclip',__('focused_learning.resources')], 'support' => ['life-buoy',__('focused_learning.support')]] as $key => [$icon, $label])
                    <a href="{{ $lessonUrl(['viewer' => $viewerKey, 'tab' => $key]) }}#lesson-section"
                        @if($tab === $key) aria-current="page" @endif>
                        <x-workspace-icon :name="$icon" />{{ $label }}
                    </a>
                @endforeach
            </nav>
            <div id="lesson-section" class="fl-tab-content">
                @include('learning.partials.lesson-'.$tab)
            </div>
        </section>
    </div>
    @include('learning.partials.outline', ['showCurriculumLink' => true])
</div>
</div>
@endsection
