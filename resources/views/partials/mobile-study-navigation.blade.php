@php
    // Keep canonical public destination routes and the current locale without JavaScript.
    // Dictionary is an existing public deployment path; use the canonical path rather than
    // assuming its independently deployed feature has a particular Laravel route name.
    $studyLinks = [
        ['courses.index', null, 'nav_courses', 'courses', ['courses.show', 'learning.watch']],
        ['assessments.exams', null, 'nav_exams', 'exams', ['public.exams.*', 'learning.exam*']],
        ['assessments.quizzes', null, 'nav_quizzes', 'quizzes', ['public.quizzes.*']],
        [null, 'dictionary', 'nav_dictionary', 'dictionary', []],
        ['learning.library', null, 'nav_library', 'library', ['library.show', 'library.reader']],
    ];
    $activeIndex = null;
    $activeState = null;
    $catalog = trim($__env->yieldContent('study_catalog'));
    // Exact catalog/path wins over a related detail page or a view section.
    foreach ($studyLinks as $index => [$routeName, $path, $label, $icon, $related]) {
        if ($routeName ? request()->routeIs($routeName) : request()->is($path)) {
            $activeIndex = $index;
            $activeState = 'page';
            break;
        }
    }
    if ($activeIndex === null) {
        foreach ($studyLinks as $index => [$routeName, $path, $label, $icon, $related]) {
            if (($routeName && ($catalog === $routeName || ($related && request()->routeIs(...$related))))
                || ($path && request()->is($path.'/*'))) {
                $activeIndex = $index;
                $activeState = 'true';
                break;
            }
        }
    }
@endphp
<nav class="public-mobile-nav hidden" data-mobile-study-navigation aria-label="{{ __('frontend.study_navigation') }}"
    @if($activeIndex !== null) data-active-index="{{ $activeIndex }}" @endif>
    <div class="public-mobile-nav-items">
        <span class="public-mobile-nav-indicator" data-mobile-study-indicator aria-hidden="true"></span>
        @foreach($studyLinks as $index => [$routeName, $path, $label, $icon, $related])
            <a href="{{ $routeName ? route($routeName, ['lang' => app()->getLocale()]) : url('/'.$path).'?'.http_build_query(['lang' => app()->getLocale()]) }}"
                class="public-mobile-nav-link" data-mobile-study-link="{{ $index }}"
                @if($activeIndex === $index) aria-current="{{ $activeState }}" @endif>
                @include('partials.mobile-study-icon', ['icon' => $icon])
                <span class="public-mobile-nav-label">{{ __('frontend.'.$label) }}</span>
            </a>
        @endforeach
    </div>
</nav>
