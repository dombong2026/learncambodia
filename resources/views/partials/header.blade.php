@php
    $headerLinks = [
        ['courses.index', 'nav_courses', 'Course', 'study-course', ['courses.*']],
        ['assessments.exams', 'nav_exams', 'Exam', 'study-exam', ['assessments.exams', 'public.exams.*', 'learning.exam*']],
        ['assessments.quizzes', 'nav_quizzes', 'Quiz', 'study-quiz', ['assessments.quizzes', 'public.quizzes.*']],
        ['articles.index', 'nav_articles', 'Article', 'newspaper', ['articles.*']],
    ];
@endphp
<div class="public-site-header sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur-xl dark:border-slate-800 dark:bg-slate-950/95">
    @if(filled(\App\Support\Appearance::value('header','announcement')))
        <div class="border-b border-blue-900 bg-blue-950 px-4 py-2 text-center text-xs font-semibold text-white">{{ \App\Support\Appearance::value('header','announcement') }}</div>
    @endif
    <header class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3 sm:gap-6 sm:px-6 lg:px-8">
        <a href="{{ route('home') }}" class="public-header-brand flex shrink-0 items-center gap-2.5 rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-blue-600" aria-label="{{ __(':name home', ['name' => \App\Support\PlatformBranding::name()]) }}">
            <x-brand-logo height="h-8 sm:h-10" imageClass="max-w-[164px] sm:max-w-[210px]" />
        </a>
        <div class="lc-header-search-shell relative mx-auto min-w-0 w-full max-w-[440px] flex-1">
            <div class="lc-header-category" data-dropdown data-header-control>
                <button type="button" class="lc-header-category-trigger premium-header-trigger" data-dropdown-trigger data-header-category-trigger aria-expanded="false" aria-controls="header-category-menu" aria-label="{{ __('frontend.all_categories') }}" title="{{ __('frontend.all_categories') }}">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
                </button>
                <div id="header-category-menu" data-dropdown-panel hidden class="lc-header-category-panel premium-header-panel rounded-2xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                    <div class="lc-header-compact-links" data-header-compact-links>
                        @foreach($headerLinks as [$routeName, $label, $englishLabel, $icon, $related])
                    <a data-header-destination="{{ $routeName }}" href="{{ route($routeName, ['lang' => app()->getLocale()]) }}" @if(request()->routeIs($routeName)) aria-current="page" @elseif(request()->routeIs(...$related)) aria-current="true" @endif><x-workspace-icon :name="$icon" class="lc-header-link-icon" /><span>{{ app()->getLocale() === 'en' ? $englishLabel : __('frontend.'.$label) }}</span></a>
                @endforeach
                    </div>
                    <div data-category-tray class="lc-header-category-list">
                        <a data-category-directory href="{{ route('categories.index', ['lang' => app()->getLocale()]) }}">{{ __('frontend.all_categories') }}</a>
                        @include('partials.category-tray-links')
                        <template data-category-navigation="{{ route('navigation.categories', absolute: false) }}"></template>
                        @if(\App\Support\Appearance::value('menu','show_cefr'))
                            <a href="{{ route('cefr.index', ['lang' => app()->getLocale()]) }}">CEFR A1–C2</a>
                        @endif
                    </div>
                </div>
            </div>
        <form action="{{ route('courses.index') }}" method="GET" role="search" class="public-desktop-search relative min-w-0 w-full">
            <label for="global-search" class="sr-only">{{ __('ui.search') }}</label>
            <svg viewBox="0 0 24 24" class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
            <input id="global-search" name="q" type="search" maxlength="80" value="{{ request('q', '') }}" placeholder="{{ __('frontend.search_placeholder') }}" class="w-full rounded-full border border-slate-200 bg-slate-50 py-2 pl-12 pr-5 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15 dark:border-slate-700 dark:bg-slate-900">
        </form>
            <nav class="lc-header-primary-links" data-header-primary-links aria-label="{{ __('frontend.study_navigation') }}">
                @foreach($headerLinks as [$routeName, $label, $englishLabel, $icon, $related])
                    <a data-header-destination="{{ $routeName }}" href="{{ route($routeName, ['lang' => app()->getLocale()]) }}" @if(request()->routeIs($routeName)) aria-current="page" @elseif(request()->routeIs(...$related)) aria-current="true" @endif><x-workspace-icon :name="$icon" class="lc-header-link-icon" /><span>{{ app()->getLocale() === 'en' ? $englishLabel : __('frontend.'.$label) }}</span></a>
                @endforeach
            </nav>
        </div>
        <div class="public-header-actions ml-auto flex shrink-0 items-center gap-2">
            <button type="button" class="public-mobile-search-trigger public-mobile-search-toggle hidden" popovertarget="mobile-search-panel" aria-label="{{ __('ui.search') }}">
                <x-workspace-icon name="search" class="h-5 w-5" />
            </button>
            <a class="public-mobile-search-trigger public-mobile-search-link hidden" href="{{ route('courses.index', ['lang' => app()->getLocale()]) }}" aria-label="{{ __('ui.search') }}">
                <x-workspace-icon name="search" class="h-5 w-5" />
            </a>
            @include('partials.language-menu')
            <div class="relative" data-dropdown data-header-control>
                <button type="button" data-dropdown-trigger aria-expanded="false" aria-controls="profile-menu" aria-label="{{ __('ui.account') }}" class="premium-header-trigger grid h-10 w-10 place-items-center rounded-full bg-slate-900 text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:bg-blue-700">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/></svg>
                </button>
                <div id="profile-menu" data-dropdown-panel hidden class="premium-header-panel absolute right-0 mt-2 max-h-[min(75vh,650px)] {{ auth()->check() ? 'w-[min(18rem,calc(100vw-1.5rem))]' : 'w-[min(16.5rem,calc(100vw-1.5rem))]' }} overflow-y-auto overscroll-contain rounded-2xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                    @include('partials.profile-menu-content', ['profileRole' => auth()->user()?->role])
                </div>
            </div>
        </div>
    </header>
    <form id="mobile-search-panel" popover="auto" action="{{ route('courses.index') }}" method="GET" role="search" class="public-mobile-search-panel hidden">
        <label for="mobile-search" class="sr-only">{{ __('ui.search') }}</label>
        <input id="mobile-search" name="q" type="search" maxlength="80" value="{{ request('q', '') }}" placeholder="{{ __('frontend.search_placeholder') }}" autofocus>
        <input type="hidden" name="lang" value="{{ app()->getLocale() }}">
        <button type="submit" aria-label="{{ __('pages.search') }}" class="public-mobile-search-submit">
            <x-workspace-icon name="search" class="h-5 w-5" />
        </button>
    </form>
</div>
