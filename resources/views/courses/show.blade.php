@extends('layouts.public')
@section('canonical', e(route('courses.show', $course->getRouteKey())))
@section('title', $course->title)
@section('meta_description', $course->summary)
@if($course->featured_kind === 'image' && $course->featuredMedia)
    @section('og_image', route('editor-media.show', $course->featuredMedia))
@endif
@push('public_styles')
    <link rel="stylesheet" href="{{ asset('css/learning-reader.css') }}?v=5">
@endpush
@section('content')
<x-public-detail-layout :catalog-url="route('courses.index')" :summary="$course->summary" :links="['course-overview' => __('pages.what_you_learn'), 'course-curriculum' => __('frontend.course_outline'), 'course-faq' => __('pages.faq')]" :title="$course->title" :entry="$course" :label="__('detail.course')">
    <x-slot:meta>
        @foreach($educators as $educator)
            <li><a href="{{ route('instructors.show', $educator) }}" class="underline">{{ $educator->display_name }}</a></li>
        @endforeach
        <li><x-workspace-icon name="book-open" class="h-4 w-4 text-[#b58128] dark:text-[#efbe62]"/>{{ number_format($course->lessons_count) }} {{ __('frontend.lessons') }}</li>
        <li><x-workspace-icon name="school" class="h-4 w-4 text-[#b58128] dark:text-[#efbe62]"/>{{ __('pages.mode_'.$course->delivery_mode) }}</li>
        <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>{{ __('pages.academically_reviewed') }}</li>
        @if($course->cefr_level)<li class="rounded-md bg-blue-100 px-2 py-0.5 text-blue-950 dark:bg-white/10 dark:text-white">CEFR {{ $course->cefr_level }}</li>@endif
    </x-slot:meta>
    <x-slot:rail>
        <h2 class="text-xl font-black">{{ __('frontend.start_learning') }}</h2>
        @php
            $quote = \App\Support\CoursePricing::quote($course->pricing);
            $free = $quote['model'] === 'free';
            $student = auth()->user()?->role === \App\Models\User::ROLE_STUDENT;
            $primary = 'mt-4 block w-full rounded-xl bg-[#efbe62] px-5 py-3 text-center text-xs font-black text-[#0b2f5c] hover:bg-[#ffdc91]';
            $secondary = 'mt-3 block rounded-xl border border-white/35 px-5 py-3 text-center text-xs font-bold text-white hover:bg-white/10';
        @endphp
        <x-course-price :course="$course" :quote="$quote" :localized="true" class="mt-3 text-sm font-bold text-[#f6cd7f]" />
        @if($quote['model'] !== 'free' && $existingEnrollment?->status !== 'approved')
            <p class="mt-2 text-xs leading-6 text-[#d1e0ef]">{{ __('enrollment.verification_note') }}</p>
        @endif
        @guest
            <a data-detail-auth-trigger aria-haspopup="dialog" href="{{ \App\Support\ReadingReturn::authUrl(request(), 'login') }}" class="{{ $primary }}">{{ __($free ? 'detail.enroll_free' : 'detail.enroll') }}</a>
        @elseif(!$student)
            <p class="mt-3 text-xs leading-6 text-[#d1e0ef]">{{ __('detail.student_enrollment_only') }}</p>
            <a href="{{ route(auth()->user()->homeRouteName()) }}" class="{{ $secondary }}">{{ __('frontend.open_my_workspace') }}</a>
        @elseif(!$existingEnrollment)
            @if($quote['model'] !== 'free')
                <p class="mt-3 text-xs leading-6 text-[#d1e0ef]">{{ __('detail.enroll_review_note') }}</p>
            @endif
            <form method="POST" action="{{ route('account.enrollments.store', [$course] + (app()->getLocale() === 'en' ? [] : ['lang' => app()->getLocale()])) }}">
                @csrf
                @if($quote['model'] !== 'free')
                    <input type="hidden" name="pricing_quote" value="{{ json_encode($quote, JSON_THROW_ON_ERROR) }}">
                @endif
                <button type="submit" class="{{ $primary }}">{{ __($free ? 'detail.enroll_free' : 'frontend.request_enrollment') }}</button>
            </form>
        @elseif($existingEnrollment->status === 'approved')
            <p class="mt-3 text-xs font-semibold text-[#ffe4a1]" data-enrollment-status="approved">{{ __('enrollment.status_approved') }}</p>
            <a href="{{ route('account.enrollments.show', [$existingEnrollment, 'lang' => app()->getLocale()]) }}" class="{{ $primary }}">{{ $hasStarted ? __('learning_path.continue') : __('detail.start_course') }}</a>
            <a href="{{ route('account.enrollments.resources', [$existingEnrollment, 'lang' => app()->getLocale()]) }}" class="{{ $secondary }}">{{ __('focused_learning.course_resources') }}</a>
            @if($hasStarted)
                <a href="{{ route('account.progress.index', ['enrollment' => $existingEnrollment->id] + (app()->getLocale() === 'en' ? [] : ['lang' => app()->getLocale()])) }}" class="{{ $secondary }}">{{ __('detail.learning_progress') }}</a>
            @endif
        @else
            <p class="mt-4 rounded-xl bg-white/10 p-3 text-xs font-semibold text-[#ffe4a1]" data-enrollment-status="{{ $existingEnrollment->status }}">
                {{ match ($existingEnrollment->status) {
                    'pending' => __('detail.enrollment_pending'),
                    'cancelled' => __('detail.enrollment_cancelled'),
                    'declined', 'rejected' => __('detail.enrollment_rejected'),
                    default => __('frontend.enrollment_requested'),
                } }}
            </p>
            @if($existingEnrollment->status === 'pending')
                <p class="mt-2 text-xs leading-6 text-[#d1e0ef]">{{ __('enrollment.pending_note') }}</p>
                @if($existingEnrollment->pricing_quote)
                    <p class="mt-2 text-xs text-[#d1e0ef]">{{ __('enrollment.recorded_terms') }}</p>
                    <x-course-price :course="$course" :quote="$existingEnrollment->pricing_quote" :localized="true" class="text-xs font-bold text-[#f6cd7f]" />
                @endif
            @endif
            <a href="{{ route('account.enrollments.index', ['q' => $course->public_id, 'lang' => app()->getLocale()]) }}" class="{{ $secondary }}">{{ __('frontend.view_my_enrollments') }}</a>
        @endguest
        <section class="lc-store-includes" aria-labelledby="learning-includes-title">
            <h3 id="learning-includes-title">{{ __('detail.course_includes') }}</h3>
            <ul>
            <li><x-workspace-icon name="book-open" aria-hidden="true"/>{{ trans_choice('detail.lesson_count', $course->lessons_count) }}</li>
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 2"/></svg>{{ \App\Support\LearningDuration::format($course->modules->sum(fn ($module) => $module->lessons->sum('duration_minutes'))) }}</li>
            </ul>
        </section>
        <x-learning-detail-language :record="$course" kind="course" />
    </x-slot:rail>
    <x-slot:sidebar>
        <section class="lc-support-section" data-support="getting-started">
            <h3>{{ __('pages.study_process') }}</h3>
            <ul class="lc-premium-checklist">
                @foreach([__('pages.step_account'), __($free ? 'detail.enroll_free' : 'pages.step_approval'), __('pages.step_study')] as $step)
                    <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg><span>{{ $step }}</span></li>
                @endforeach
            </ul>
        </section>

    </x-slot:sidebar>
    <x-slot:utilities>
        @foreach($educators as $educator)
            <x-instructor-social-links :profile="$educator" />
        @endforeach
        <div class="lc-store-utility-row" data-course-utilities>
            @if(auth()->user()?->role === \App\Models\User::ROLE_STUDENT)
                <form method="post" action="{{ route(($isBookmarked ?? false) ? 'account.saved-courses.destroy' : 'account.saved-courses.store', $course) }}">
                    @csrf
                    @if($isBookmarked ?? false) @method('DELETE') @endif
                    <button type="submit" class="lc-store-save" data-course-save aria-label="{{ __(($isBookmarked ?? false) ? 'saved_courses.remove' : 'saved_courses.save') }}" title="{{ __(($isBookmarked ?? false) ? 'saved_courses.remove' : 'saved_courses.save') }}">
                        <svg viewBox="0 0 24 24" fill="{{ ($isBookmarked ?? false) ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg><span>{{ __(($isBookmarked ?? false) ? 'saved_courses.saved_short' : 'saved_courses.save_short') }}</span>
                    </button>
                </form>
            @elseif(auth()->guest())
                <a class="lc-store-save" data-course-save aria-label="{{ __('saved_courses.save') }}" data-detail-auth-trigger aria-haspopup="dialog" href="{{ \App\Support\ReadingReturn::authUrl(request(), 'login') }}"><svg viewBox="0 0 24 24" fill="{{ ($isBookmarked ?? false) ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg><span>{{ __('saved_courses.save_short') }}</span></a>
            @endif
            <x-public-share :url="route('courses.show', $course->getRouteKey())" :title="$course->title" />
            <x-learning-ask />
        </div>
    </x-slot:utilities>

    <div class="lc-detail-main-group min-w-0">
        <section data-main-section="overview" id="course-overview" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7 dark:border-slate-700 dark:bg-[#152e50]">
            <h2 class="mt-2 text-xl font-black text-[#0c315c] dark:text-white">{{ __('pages.what_you_learn') }}</h2>
            <div class="rich-public-content course-learning-checklist mt-4 break-words text-sm leading-7 text-slate-700 dark:text-slate-200">
                {!! \App\Support\CourseDescriptionChecklist::render($course->description_html, filled($course->description) ? $course->description : $course->summary) !!}
            </div>
        </section>
        <section data-main-section="curriculum" id="course-curriculum" class="scroll-mt-40 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7 dark:border-slate-700 dark:bg-[#102d51]">
            <h2 class="text-xl font-bold">{{ __('frontend.course_outline') }}</h2>
            <div class="lc-curriculum-toolbar" data-curriculum-toolbar>
                <span class="lc-curriculum-total" data-curriculum-total>{{ $course->modules->count() }} {{ __('pages.modules') }} · {{ trans_choice('detail.lesson_count', $course->lessons_count) }} · {{ \App\Support\LearningDuration::format($course->modules->sum(fn ($module) => $module->lessons->sum('duration_minutes'))) }}</span>
                @if($course->modules->isNotEmpty())
                    <div class="flex flex-wrap gap-2" data-curriculum-controls hidden>
                        <button type="button" data-curriculum-expand class="lc-detail-control">{{ __('detail.expand_all') }}</button>
                        <button type="button" data-curriculum-collapse class="lc-detail-control">{{ __('detail.collapse_all') }}</button>
                    </div>
                @endif
            </div>
            <div class="mt-5 space-y-3" data-curriculum-modules>
                @forelse($course->modules as $module)
                    <details @if($loop->first) open @endif class="course-outline-module group rounded-xl border border-slate-200 bg-slate-50 text-[#12355c] dark:border-[#355475] dark:bg-[#17395f] dark:text-slate-100">
                        <summary class="flex cursor-pointer items-center justify-between gap-2 rounded-xl px-3 py-3 text-sm font-bold sm:gap-4 sm:px-4">
                            <span class="flex min-w-0 items-center gap-2 sm:gap-3">
                                <span class="lc-sequence-number" data-module-number>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="min-w-0 break-words">{{ $module->title }}</span>
                            </span>
                            <span class="flex shrink-0 items-center gap-1.5 text-xs font-semibold text-slate-600 dark:text-slate-300">{{ trans_choice('detail.lesson_count', $module->lessons->count()) }} · {{ \App\Support\LearningDuration::format($module->lessons->sum('duration_minutes')) }} <x-workspace-icon name="chevron-down" class="h-4 w-4 transition group-open:rotate-180"/></span>
                        </summary>
                        @if($module->lessons->isEmpty())
                            <p class="border-t border-slate-200 px-4 py-3 text-sm text-slate-600 dark:border-[#355475] dark:text-slate-300">{{ __('detail.no_module_lessons') }}</p>
                        @else
                            <ul class="divide-y divide-slate-200 rounded-b-xl border-t border-slate-200 bg-white dark:divide-[#355475] dark:border-[#355475] dark:bg-[#122b48]" aria-label="{{ __('frontend.lessons') }}">
                                @foreach($module->lessons as $lesson)
                                    <li class="lc-outline-lesson flex items-start justify-between gap-3 px-3 py-3 text-sm sm:px-4">
                                        <span class="flex min-w-0 items-start gap-2 break-words">
                                            <svg class="lc-outline-lesson-icon" data-outline-icon="{{ $lesson->outline_icon_type }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                                <path d="{{ match ($lesson->outline_icon_type) {
                                                    'youtube' => 'M3 6q0-2 3-2h12q3 0 3 2v12q0 2-3 2H6q-3 0-3-2z M10 8l6 4-6 4z',
                                                    'video' => 'M3 5h13v14H3z M16 10l5-4v12l-5-4',
                                                    'audio' => 'M3 14v-3a9 9 0 0 1 18 0v3 M3 14h4v7H5a2 2 0 0 1-2-2z M21 14h-4v7h2a2 2 0 0 0 2-2z',
                                                    'pdf' => 'M5 2h9l5 5v15H5z M14 2v5h5 M8 17l3-7 3 7 M9 15h4',
                                                    'word' => 'M5 2h9l5 5v15H5z M14 2v5h5 M8 10l2 8 2-5 2 5 2-8',
                                                    'spreadsheet' => 'M4 3h16v18H4z M4 8h16 M4 13h16 M4 17h16 M11 8v13',
                                                    'image' => 'M3 4h18v16H3z M3 16l5-5 5 5 3-3 5 5 M16 8h.01',
                                                    'code' => 'm8 7-5 5 5 5 M16 7l5 5-5 5 M14 4l-4 16',
                                                    'attachment' => 'm8 15 8-8a2 2 0 0 1 3 3l-9 9a4 4 0 0 1-6-6l9-9',
                                                    'button' => 'M3 6h18v12H3z M9 12h6 M12 9l3 3-3 3',
                                                    default => 'M5 2h9l5 5v15H5z M14 2v5h5 M8 11h8 M8 15h8 M8 18h6',
                                                } }}"/>
                                            </svg>
                                            <span class="min-w-0">{{ $lesson->title }}</span>
                                        </span>
                                        <span class="shrink-0 tabular-nums text-slate-600 dark:text-slate-300">{{ \App\Support\LearningDuration::format($lesson->duration_minutes) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </details>
                @empty
                    <p class="rounded-xl border border-dashed border-slate-300 p-5 text-sm text-slate-600 dark:border-slate-600 dark:text-slate-200">{{ __('frontend.no_outline') }}</p>
                @endforelse
            </div>
        </section>
        <x-learning-detail-metadata :record="$course" kind="course" />
    </div>

    <div class="lc-detail-main-group lc-detail-secondary">
        @include('promo-player.placement', ['placement' => 'sidebar'])
        @if($educators->isNotEmpty())
        <section data-main-section="instructors" id="course-instructors" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-[#152e50]">
            <div class="space-y-3">
                @foreach($educators as $profile)
                    <a href="{{ route('instructors.show',$profile) }}" class="flex items-center gap-3 rounded-2xl border border-slate-100 p-4 hover:border-[#e6bc70] dark:border-slate-700">
                        <span class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-[#153c69] text-xl font-black text-[#e8bd62]">{{ mb_strtoupper(mb_substr($profile->display_name,0,1)) }}</span>
                        <span class="min-w-0 flex-1"><strong class="block text-sm">{{ $profile->display_name }}</strong><small class="mt-1 block text-xs text-slate-500 dark:text-slate-300">{{ $profile->headline }}</small></span>
                        <x-workspace-icon name="arrow-up-right" class="h-4 w-4 text-[#b78a36]"/>
                    </a>
                @endforeach
            </div>
        </section>
        @endif
        <section data-main-section="faq" id="course-faq" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-[#152e50]">
            <h2 class="text-xl font-bold">{{ __('pages.faq') }}</h2>
            @foreach([
                [__('pages.faq_one'), __($free ? 'detail.free_enroll_note' : 'detail.paid_enrollment_faq')],
                [__('pages.faq_two'), __('pages.faq_two_answer')],
                [__('detail.preview_question'), __('pages.lesson_preview_note')],
            ] as [$question, $answer])
                <details class="lc-detail-faq">
                    <summary><span class="lc-faq-number" data-faq-number>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><span class="lc-faq-question">{{ $question }}</span><x-workspace-icon name="chevron-down" class="lc-faq-chevron h-4 w-4" aria-hidden="true"/></summary>
                    <p>{{ $answer }}</p>
                </details>
            @endforeach
        </section>
    </div>
</x-public-detail-layout>
@if($relatedCourses->isNotEmpty())
<section class="lc-detail-related border-t border-slate-200 bg-white py-12 dark:border-slate-800 dark:bg-[#112a4a]">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <h2 class="text-2xl font-black text-[#102f5a] dark:text-white">{{ __('pages.related_courses') }}</h2>
        <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach($relatedCourses as $related)<x-public-course-card :course="$related" :show-corner-icon="false" />@endforeach
        </div>
    </div>
</section>
@endif
@endsection
