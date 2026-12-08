<div data-student-learning-panels class="mt-5 grid gap-5 xl:grid-cols-2">
    <section data-student-results class="workspace-panel min-w-0 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-extrabold">{{ __('student_dashboard.results') }}</h2>
            <a href="{{ route('account.assessments.index') }}" class="text-xs font-bold text-blue-700 dark:text-blue-300" style="color:var(--ws-primary,inherit)">{{ __('student_dashboard.assessments') }}</a>
        </div>
        <ul class="mt-4 divide-y divide-slate-200 dark:divide-slate-700">
            @forelse($recentResults as $result)
                <li>
                    <a href="{{ $result['url'] }}" class="flex min-w-0 items-center justify-between gap-3 rounded-lg py-3 focus-visible:outline-2">
                        <span class="min-w-0 flex-1">
                            <strong class="block break-words text-sm">{{ $result['title'] }}</strong>
                            <span class="mt-1 block text-xs text-slate-500 dark:text-slate-400" style="color:var(--ws-muted,inherit)">{{ __('student_dashboard.'.$result['kind']) }} · {{ $result['date']->translatedFormat('M j, Y') }}</span>
                        </span>
                        <span class="shrink-0 text-sm font-bold tabular-nums">{{ $result['score'] === null ? __('student_dashboard.submitted') : $result['score'].'%' }}</span>
                    </a>
                </li>
            @empty
                <li class="py-4 text-sm text-slate-500 dark:text-slate-400">{{ __('student_dashboard.no_results') }}</li>
            @endforelse
        </ul>
        <div class="mt-3 flex flex-wrap gap-4 text-xs font-bold">
            <a href="{{ route('assessments.quizzes') }}">{{ __('student_dashboard.browse_quizzes') }}</a>
            <a href="{{ route('assessments.exams') }}">{{ __('student_dashboard.browse_exams') }}</a>
            <a href="{{ route('account.practice.history') }}">{{ __('dashboard.practice_attempts') }}</a>
        </div>
    </section>

    <section data-student-study-week class="workspace-panel min-w-0 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-extrabold">{{ __('student_dashboard.study_activity') }}</h2>
            <a href="{{ route('account.planner.index') }}" class="text-xs font-bold">{{ __('dashboard.student_planner') }}</a>
        </div>
        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400" style="color:var(--ws-muted,inherit)">{{ __('student_dashboard.last_seven_days') }}</p>
        <p class="mt-4 text-2xl font-extrabold tabular-nums">{{ __('student_dashboard.active_days', ['count' => count(array_filter($studyWeek, fn ($day) => $day['active']))]) }}</p>
        <ol class="mt-5 grid grid-cols-7 gap-1 text-center">
            @foreach($studyWeek as $day)
                <li class="min-w-0" aria-label="{{ $day['date'] }}: {{ __('student_dashboard.'.($day['active'] ? 'active' : 'inactive')) }}">
                    <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ $day['label'] }}</span>
                    <span aria-hidden="true" class="mx-auto mt-2 grid h-7 w-7 place-items-center rounded-full border border-slate-300 text-xs font-bold dark:border-slate-600 {{ $day['active'] ? 'bg-blue-700 text-white' : '' }}" @if($day['active']) style="background:var(--ws-primary,#1d4ed8);color:var(--ws-button-ink,#fff)" @endif>{{ $day['active'] ? '✓' : '–' }}</span>
                </li>
            @endforeach
        </ol>
        <p class="mt-4 text-xs leading-6 text-slate-500 dark:text-slate-400">{{ __('student_dashboard.activity_detail') }} {{ __('dashboard.activity_not_attendance') }}</p>
        <a href="{{ route('account.progress.index') }}" class="mt-3 inline-block text-xs font-bold">{{ __('dashboard.course_progress') }}</a>
    </section>

    <section data-student-saved class="workspace-panel min-w-0 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-extrabold">{{ __('saved_courses.title') }} <span class="text-sm tabular-nums">({{ $savedCount }})</span></h2>
            <a href="{{ route('account.saved-courses.index') }}" class="text-xs font-bold">{{ __('dashboard.look_at') }}</a>
        </div>
        <ul class="mt-4 divide-y divide-slate-200 dark:divide-slate-700">
            @forelse($savedCourses as $bookmark)
                <li>
                    <a href="{{ route('courses.show', ['course' => $bookmark->course->getRouteKey()]) }}" class="flex min-w-0 items-center gap-3 rounded-lg py-3 focus-visible:outline-2">
                        <x-workspace-icon name="book-open" class="h-5 w-5 shrink-0" />
                        <span class="min-w-0 flex-1">
                            <strong class="block break-words text-sm">{{ $bookmark->course->title }}</strong>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $bookmark->course->category?->name }} · {{ $bookmark->course->cefr_level ?? __('saved_courses.all_levels') }}</span>
                        </span>
                        <x-workspace-icon name="arrow-up-right" class="h-4 w-4 shrink-0" />
                    </a>
                </li>
            @empty
                <li class="py-4 text-sm text-slate-500 dark:text-slate-400">{{ __('saved_courses.empty') }}</li>
            @endforelse
        </ul>
        <a href="{{ route('account.courses.index') }}" class="mt-3 inline-block text-xs font-bold">{{ __('saved_courses.browse') }}</a>
    </section>

    <section data-student-recommendations class="workspace-panel min-w-0 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-extrabold">{{ __('student_dashboard.recommendations') }}</h2>
            <a href="{{ route('learning.recommendations') }}" class="text-xs font-bold">{{ __('dashboard.look_at') }}</a>
        </div>
        <p class="mt-2 text-xs leading-6 text-slate-500 dark:text-slate-400">{{ __('student_dashboard.recommendation_detail') }}</p>
        <ul class="mt-2 divide-y divide-slate-200 dark:divide-slate-700">
            @forelse($recommendations as $course)
                <li>
                    <a href="{{ route('courses.show', ['course' => $course->getRouteKey()]) }}" class="flex min-w-0 items-center gap-3 rounded-lg py-3 focus-visible:outline-2">
                        <x-workspace-icon name="book-open" class="h-5 w-5 shrink-0" />
                        <span class="min-w-0 flex-1">
                            <strong class="block break-words text-sm">{{ $course->title }}</strong>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $course->category?->name }} · {{ $course->cefr_level ?? __('saved_courses.all_levels') }}</span>
                        </span>
                        <x-workspace-icon name="arrow-up-right" class="h-4 w-4 shrink-0" />
                    </a>
                </li>
            @empty
                <li class="py-4 text-sm text-slate-500 dark:text-slate-400">{{ __('student_dashboard.no_recommendations') }}</li>
            @endforelse
        </ul>
        <a href="{{ route('account.courses.index') }}" class="mt-3 inline-block text-xs font-bold">{{ __('dashboard.browse_catalogue') }}</a>
    </section>
</div>
