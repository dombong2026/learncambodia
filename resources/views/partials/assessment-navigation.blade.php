{{-- Native fragment navigation preserves every existing form input and timer. --}}
<nav data-assessment-navigation aria-label="{{ __('assessment_experience.navigation') }}" class="workspace-panel rounded-xl border border-slate-200 p-4 dark:border-slate-700" style="background:var(--ws-surface,transparent);border-color:var(--ws-line,currentColor)">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-bold">{{ __('assessment_experience.navigation') }}</h2>
        <span class="text-xs">{{ __('specialized_exam.questions', ['count' => count($attempt->snapshot['questions'])]) }}</span>
    </div>
    <label class="mt-2 block text-xs font-semibold">
        <span data-exam-progress>{{ __('assessment_experience.progress') }}</span>
        <progress data-exam-meter class="mt-1 block w-full" style="accent-color:var(--ws-primary,#2563eb)" value="0" max="{{ max(1,count($attempt->snapshot['questions'])) }}"></progress>
    </label>
    <details class="mt-3">
        <summary class="cursor-pointer text-sm font-semibold">{{ __('assessment_experience.jump') }}</summary>
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach($attempt->snapshot['questions'] as $index => $question)
                <a href="#assessment-question-{{ $index + 1 }}" aria-label="{{ __('assessment_experience.question', ['number' => $index + 1]) }}" class="inline-flex h-11 min-w-[2.75rem] items-center justify-center rounded-lg border border-slate-300 px-2 text-sm font-semibold dark:border-slate-600" style="border-color:var(--ws-line,currentColor)">{{ $index + 1 }}</a>
            @endforeach
        </div>
    </details>
</nav>
