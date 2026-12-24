@props(['showcase','role'])
@php
    $dashboardAction = \App\Support\WorkspaceMenu::topAction($role);
    $heroIcon = match($role) {
        'admin' => 'chart-column',
        'instructor' => 'presentation',
        'student' => 'book-open',
        'developer' => 'terminal',
        default => 'layout',
    };
@endphp
<section data-dashboard-showcase @if($role === 'admin') data-dashboard-admin-showcase @endif aria-label="{{ __('dashboard.feature_overview') }}" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="min-w-0">
            <p class="mb-1 text-[11px] font-extrabold uppercase tracking-[.16em] text-[#b07918] dark:text-[#f5cd71]">{{ __('dashboard.feature_overview') }}</p>
            <h2 class="learning-hero-title text-[1.75rem] font-black text-slate-950 dark:text-slate-50 sm:text-3xl xl:text-[2.05rem]">{{ $showcase['greeting'] }}</h2>
        </div>
        <div data-dashboard-actions class="flex shrink-0 flex-wrap items-center gap-2">
        @if(is_array($dashboardAction) && filled($dashboardAction['url'] ?? null) && filled($dashboardAction['label'] ?? null))
            <a href="{{ $dashboardAction['url'] }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-bold text-blue-800 shadow-sm transition hover:border-blue-300 hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-slate-700 dark:bg-slate-900 dark:text-blue-300 dark:hover:bg-slate-800">{{ $dashboardAction['label'] }}</a>
        @endif
        <a href="{{ $showcase['status_url'] ?? $showcase['feature_url'] }}" data-dashboard-status class="platform-hover-surface platform-hover-positive inline-flex shrink-0 items-center gap-2 rounded-full border border-[#d8e9d9] bg-[#edf8ee] px-4 py-2.5 text-xs font-extrabold text-[#227248] transition dark:border-[#356c55] dark:bg-[#1e4938] dark:text-[#aff0c2]">
            <span class="h-2.5 w-2.5 rounded-full bg-[#31a064]" aria-hidden="true"></span>
            <span>{{ $showcase['status'] }}: <span class="tabular-nums">{{ \App\Support\DashboardNumber::compact($showcase['status_count']) }}</span></span>
        </a>
        </div>
    </div>
    <div data-dashboard-card-grid @if($role === 'admin') data-dashboard-admin-grid @endif class="grid items-stretch gap-5 xl:grid-cols-[1.26fr_1fr_1fr]">
        <section @if($role === 'admin') data-dashboard-admin-performance @endif class="premium-card premium-card-on-navy learning-dashboard-panel learning-dashboard-navy flex min-w-0 flex-col p-6 sm:p-7" aria-label="{{ $showcase['feature_title'] }}">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[11px] font-extrabold uppercase tracking-[.12em] text-[#ffd476]">{{ __('dashboard.feature_overview') }}</p>
                    <h3 class="premium-card-content mt-2 text-lg font-black leading-6 text-white sm:text-xl">{{ $showcase['feature_title'] }}</h3>
                    <p class="mt-1 text-xs leading-5 text-[#b7cce5]">{{ $showcase['feature_description'] }}</p>
                </div>
                <span class="premium-corner-icon" aria-hidden="true"><x-workspace-icon :name="$heroIcon" /></span>
            </div>
            @if(count($showcase['rings']) > 0)
                <div class="my-7 grid flex-1 {{ count($showcase['rings']) > 1 ? 'grid-cols-2' : 'grid-cols-1' }} items-start justify-items-center gap-4">
                    @foreach($showcase['rings'] as $ring)
                        <a href="{{ $ring['url'] }}" class="group flex min-w-0 w-full flex-col items-center rounded-2xl px-1 text-center transition hover:bg-white/5 focus-visible:outline-2 focus-visible:outline-[#ffca65]">
                            <p data-dashboard-ring-label class="mb-3 min-h-[38px] w-full break-words text-xs font-bold leading-[1.55] text-[#e7eef9]">{{ $ring['label'] }}</p>
                            <div class="relative grid h-24 w-24 shrink-0 place-items-center sm:h-[116px] sm:w-[116px]">
                                <svg viewBox="0 0 100 100" class="learning-progress-ring absolute inset-0 h-full w-full -rotate-90" role="img" aria-label="{{ $ring['label'] }}: {{ $ring['percent'] === null ? __('dashboard.unavailable') : $ring['percent'].'%' }}">
                                    <circle cx="50" cy="50" r="40" fill="none" stroke="#4c678b" stroke-width="10" />
                                    @if($ring['percent'] !== null)
                                        <circle cx="50" cy="50" r="40" fill="none" stroke="#f7bb42" stroke-width="10" stroke-linecap="round" pathLength="100" stroke-dasharray="{{ $ring['percent'] }} 100" />
                                    @endif
                                </svg>
                                <strong data-dashboard-ring-value class="text-[1.55rem] font-black tabular-nums tracking-tight text-white sm:text-[1.75rem]">{{ $ring['percent'] === null ? '—' : $ring['percent'].'%' }}</strong>
                            </div>
                            <span data-dashboard-ring-caption class="mt-3 min-h-[30px] text-xs font-semibold tabular-nums leading-5 text-[#b8cfe8]">{{ $ring['caption'] }}</span>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="my-7 flex flex-1 flex-col items-center justify-center rounded-2xl border border-dashed border-white/25 px-5 py-7 text-center">
                    <x-workspace-icon name="book-open" class="h-9 w-9 text-[#f7bb42]" />
                    <p class="mt-3 text-sm font-bold text-white">{{ __('dashboard.no_course_current') }}</p>
                    <p class="mt-2 text-xs leading-6 text-[#b8cfe8]">{{ __('dashboard.no_course_detail') }}</p>
                </div>
            @endif
            <div class="flex justify-center">
                <a href="{{ $showcase['feature_url'] }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#f4f6fb] px-5 py-2.5 text-xs font-black text-[#0c2d5b] transition hover:bg-[#ffdf9c] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#ffd474]">
                    {{ $showcase['feature_link'] }}
                </a>
            </div>
        </section>

        <section class="premium-card learning-dashboard-panel flex min-w-0 flex-col p-6 sm:p-7" aria-label="{{ $showcase['timeline_title'] }}">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-[.1em] text-slate-500 dark:text-slate-400">{{ __('dashboard.recent_activity') }}</p>
                    <h3 class="mt-2 text-lg font-black leading-6 text-[#0d2d5b] dark:text-[#fce0a7]">{{ $showcase['timeline_title'] }}</h3>
                </div>
                <span class="premium-corner-icon" aria-hidden="true"><x-workspace-icon name="calendar" /></span>
            </div>
            @if($role === 'admin')
                <ul data-dashboard-review-rows class="mt-6 flex flex-1 flex-col gap-3">
                    @forelse($showcase['timeline'] as $item)
                        @php
                            $reviewIcon = match($item['label']) {
                                __('dashboard.course_reviews') => 'book-open',
                                __('dashboard.enrollment_reviews') => 'user-check',
                                __('dashboard.homework_reviews') => 'clipboard-check',
                                __('dashboard.appearance_reviews') => 'palette',
                                default => 'list-check',
                            };
                        @endphp
                        <li>
                            <a data-dashboard-review-row href="{{ $item['url'] }}" class="group flex items-center gap-3 rounded-2xl border border-[#e6ecf3] bg-[#f5f7fa] p-4 transition hover:border-[#f5c45c] hover:bg-[#fff7e5] focus-visible:outline-2 focus-visible:outline-[#eab147] dark:border-[#294665] dark:bg-[#193658] dark:hover:border-[#f4c45c]">
                                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-[#fff0c9] text-[#ba8021] dark:bg-[#4d3f27] dark:text-[#ffd37b]"><x-workspace-icon :name="$reviewIcon" class="h-5 w-5" /></span>
                                <span class="min-w-0 flex-1 text-xs font-bold leading-5 text-[#203552] dark:text-[#e7effb]">{{ $item['label'] }}</span>
                                <span data-dashboard-review-count class="shrink-0 text-xl font-black tabular-nums text-[#0d2d5b] dark:text-white">{{ $item['when'] }}</span>
                            </a>
                        </li>
                    @empty
                        <li class="rounded-2xl border border-dashed border-slate-200 p-5 text-xs leading-7 text-slate-500 dark:border-[#365274] dark:text-slate-400">{{ $showcase['timeline_empty'] }}</li>
                    @endforelse
                </ul>
            @else
            <ul data-dashboard-role-rows class="mt-6 flex flex-1 flex-col gap-3">
                @forelse($showcase['timeline'] as $item)
                    @php
                        $timelineIcon = match($role) {
                            'student' => 'calendar-check',
                            'instructor' => 'clipboard-check',
                            'developer' => match($item['label']) {
                                __('dashboard.active_tokens') => 'key-round',
                                __('dashboard.expired_tokens') => 'history',
                                default => 'terminal',
                            },
                            default => 'calendar',
                        };
                    @endphp
                    <li>
                        <a data-dashboard-role-row href="{{ $item['url'] }}" class="group flex items-center gap-3 rounded-2xl border border-[#e6ecf3] bg-[#f5f7fa] p-4 transition hover:border-[#f5c45c] hover:bg-[#fff7e5] focus-visible:outline-2 focus-visible:outline-[#eab147] dark:border-[#294665] dark:bg-[#193658] dark:hover:border-[#f4c45c]">
                            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-[#fff0c9] text-[#ba8021] dark:bg-[#4d3f27] dark:text-[#ffd37b]"><x-workspace-icon :name="$timelineIcon" class="h-5 w-5" /></span>
                            <span class="min-w-0 flex-1">
                                <span data-dashboard-role-label class="block text-xs font-bold leading-5 text-[#203552] dark:text-[#e7effb]">{{ $item['label'] }}</span>
                                @if(filled($item['sub']))
                                    <span data-dashboard-role-detail class="mt-1 block text-xs text-slate-600 dark:text-slate-300">{{ $item['sub'] }}</span>
                                @endif
                            </span>
                            <span data-dashboard-role-meta data-dashboard-role-urgency="{{ $item['urgency'] }}" class="shrink-0 tabular-nums {{ $role === 'developer' ? 'text-xl font-black text-[#0d2d5b] dark:text-white' : 'text-xs font-bold text-[#0d2d5b] dark:text-[#e7effb]' }}">{{ $item['when'] }}</span>
                        </a>
                    </li>
                @empty
                    <li data-dashboard-role-empty class="rounded-2xl border border-dashed border-slate-200 p-5 text-xs leading-7 text-slate-500 dark:border-[#365274] dark:text-slate-400">{{ $showcase['timeline_empty'] }}</li>
                @endforelse
            </ul>
            @endif
        </section>

        @if($role === 'admin')
            <x-dashboard-admin-summary panel="assessments" :title="__('dashboard.assessment_activity')" :items="$showcase['assessment_activity']" icon="chart-column" />
        @endif

        <section @if($role === 'admin') data-dashboard-admin-actions @endif class="learning-dashboard-panel flex min-w-0 flex-col p-6 sm:p-7" aria-label="{{ $showcase['actions_title'] }}">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-[.1em] text-slate-500 dark:text-slate-400">{{ __('dashboard.feature_detail') }}</p>
                    <h3 class="mt-2 text-lg font-black leading-6 text-[#0d2d5b] dark:text-[#fce0a7]">{{ $showcase['actions_title'] }}</h3>
                </div>
                <span class="premium-corner-icon" aria-hidden="true"><x-workspace-icon name="clipboard-check" /></span>
            </div>
            <div class="mt-6 flex flex-1 flex-col gap-3">
                @foreach($showcase['actions'] as $action)
                    <a href="{{ $action['url'] }}" class="platform-hover-surface flex items-center gap-3 rounded-2xl border border-[#e6ecf3] bg-[#f5f7fa] p-4 transition dark:border-[#294665] dark:bg-[#193658]">
                        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-[#fff0c9] text-[#986614] dark:bg-[#4d3f27] dark:text-[#ffd37b]"><x-workspace-icon :name="$action['icon']" class="h-5 w-5" /></span>
                        <span class="min-w-0 flex-1 text-xs font-bold leading-5 text-[#203552] dark:text-[#e7effb]">{{ $action['label'] }}</span>
                        <span class="text-xl font-black tabular-nums text-[#0d2d5b] dark:text-white" title="{{ number_format($action['count']) }}">{{ \App\Support\DashboardNumber::compact($action['count']) }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    </div>
</section>
