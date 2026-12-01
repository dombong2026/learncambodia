@props(['course', 'showSummary' => true, 'showCornerIcon' => true, 'homeCard' => false])
<article class="premium-card {{ $homeCard ? 'sr-course-card' : '' }} group flex h-full min-w-0 flex-col rounded-3xl border border-slate-200 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-[#e4b456] hover:shadow-xl dark:border-slate-800 dark:bg-slate-900">
    @if($course->featured_kind === 'image' && $course->featuredMedia)
        <img class="{{ $homeCard ? 'sr-course-media' : '' }} mb-4 aspect-video w-full rounded-xl object-cover" src="{{ route('editor-media.show', $course->featuredMedia) }}" alt="{{ $course->featured_alt ?? '' }}" loading="lazy" decoding="async">
    @elseif($course->featured_kind === 'color' && preg_match('/^#[a-f0-9]{6}$/D', $course->featured_value ?? ''))
        <div class="{{ $homeCard ? 'sr-course-media' : '' }} mb-4 aspect-video rounded-xl" style="background-color: {{ $course->featured_value }}" aria-hidden="true"></div>
    @elseif($homeCard)
        <div class="sr-course-media sr-course-placeholder mb-4 aspect-video w-full rounded-xl" aria-hidden="true"></div>
    @elseif($showCornerIcon)
        <span class="premium-corner-icon" aria-hidden="true"><x-workspace-icon name="book-open" /></span>
    @endif
    <div class="premium-card-content {{ $homeCard ? 'sr-course-meta' : '' }} flex flex-wrap items-center gap-2 text-xs font-bold">
        <span class="rounded-full bg-[#fff2d1] px-3 py-1 text-[#8b5a12] dark:bg-amber-950 dark:text-amber-300">{{ $course->category?->code }}</span>
        @if($course->cefr_level)<span class="rounded-full bg-slate-100 px-3 py-1 text-slate-600 dark:bg-slate-800 dark:text-slate-300">CEFR {{ $course->cefr_level }}</span>@endif
        <span class="{{ $homeCard ? 'sr-course-delivery' : '' }} ml-auto text-slate-400">{{ ucfirst($course->delivery_mode) }}</span>
    </div>
    <h3 @class(['premium-card-content mt-5 text-xl font-black leading-snug text-[#0d2d5b] dark:text-white', 'flex-1' => ! $showSummary])><a href="{{ route('courses.show',$course->getRouteKey()) }}" class="rounded focus-visible:outline-2 focus-visible:outline-blue-600 hover:underline">{{ $course->title }}</a></h3>
    @if($showSummary)
        <p class="premium-card-content mt-3 flex-1 text-sm leading-7 text-slate-600 dark:text-slate-400">{{ $course->summary }}</p>
    @endif
    <div class="premium-card-content {{ $homeCard ? 'sr-course-footer' : '' }} mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
        <x-course-price :course="$course" class="text-xs text-slate-700 dark:text-slate-200" />
        <span class="{{ $homeCard ? 'sr-course-lessons' : '' }} text-xs font-semibold text-slate-500">{{ $course->lessons_count ?? $course->lessons()->count() }} {{ __('frontend.lessons') }}</span>
        <a href="{{ route('courses.show',$course->getRouteKey()) }}" class="{{ $homeCard ? 'sr-course-action' : '' }} inline-flex items-center gap-1 rounded-full bg-[#0c2d5b] px-4 py-2.5 text-xs font-bold text-white transition hover:bg-[#1c4a83] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#dca64e]">{{ __('frontend.view_course') }}</a>
    </div>
</article>
