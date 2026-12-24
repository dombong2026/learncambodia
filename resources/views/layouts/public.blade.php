<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    @hasSection('public_robots')
        <meta name="robots" content="@yield('public_robots')">
    @endif
    @php
        $locale = app()->getLocale();
        $socialLocale = ['en' => 'en_US', 'km' => 'km_KH', 'zh' => 'zh_CN'][$locale] ?? 'en_US';
        $socialUrl = url()->query(url()->current(), ['lang' => $locale]);
        $meta = \App\Support\PlatformBranding::pageMeta(
            $__env->getSection('title'),
            $__env->getSection('meta_description'),
            $__env->getSection('og_image'),
        );
    @endphp
    <title>{{ $meta['title'] }}</title>
    <meta name="description" content="{{ $meta['description'] }}">
    <meta property="og:site_name" content="{{ \App\Support\PlatformBranding::name() }}">
    <meta property="og:url" content="{{ $socialUrl }}">
    <meta property="og:locale" content="{{ $socialLocale }}">
    <meta property="og:title" content="{{ $meta['title'] }}">
    <meta property="og:description" content="{{ $meta['description'] }}">
    @if($meta['image'])
        <meta property="og:image" content="{{ $meta['image'] }}">
        @hasSection('assessment_image_alt')
            <meta property="og:image:alt" content="{{ $__env->getSection('assessment_image_alt') }}">
            <meta name="twitter:image" content="{{ $meta['image'] }}">
            <meta name="twitter:image:alt" content="{{ $__env->getSection('assessment_image_alt') }}">
        @endif
        <meta name="twitter:card" content="summary_large_image">
    @endif
    @hasSection('canonical')
        <link rel="canonical" href="@yield('canonical')">
    @endif
    @include('partials.brand-head')
    @include('partials.theme-boot')
    @include('partials.audio-player-head')
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
    <link rel="stylesheet" href="{{ asset('css/public-mobile-navigation.css') }}?v=18">
    @stack('public_styles')
    @php
        $usePublicFrame = $__env->hasSection('public_not_found') || request()->routeIs(
            'home', 'public.search', 'categories.*', 'courses.index', 'courses.show', 'articles.*',
            'authors.*', 'instructors.*', 'students.*', 'cefr.*',
            'assessments.exams', 'assessments.quizzes', 'assessments.show',
            'public.exams.*', 'public.quizzes.*', 'specialized-exams.show',
            'learning.exams', 'learning.exam.show', 'learning.reading',
            'learning.library', 'library.show', 'library.reader',
            'learning.recommendations', 'learning.leaderboard',
            'help.*', 'information.show', 'placement.*', 'pages.show', 'policies.*', 'certificates.verify',
        ) || (auth()->guest() && request()->routeIs('learning.studio', 'specialized-exams.attempts.show'));
    @endphp
    @if($usePublicFrame)
        <link rel="stylesheet" href="{{ asset('css/public-frame.css') }}?v=4">
    @endif

    @php
        $websiteSkin = \App\Support\WebsiteSkinState::active();
        // UI.13.2: catalog hero only; the accepted single learning layout remains intact.
        $catalogHero = request()->routeIs('courses.index', 'assessments.exams', 'assessments.quizzes', 'learning.exams');
        $assessmentPreview = request()->routeIs('assessments.exams', 'assessments.quizzes', 'assessments.show', 'public.exams.show', 'public.quizzes.show', 'learning.exams', 'learning.exam.show', 'specialized-exams.show');
        // UI.13: only editorial/discovery routes; approved learning pages and runners are excluded.
        $refinePublicFrame = $usePublicFrame && request()->routeIs(
            'home', 'public.search', 'categories.*', 'articles.*', 'authors.*', 'instructors.*', 'students.*',
            'cefr.*', 'learning.reading', 'learning.library', 'library.show', 'library.reader',
            'learning.recommendations', 'learning.leaderboard', 'help.*', 'information.show',
            'placement.*', 'pages.show', 'policies.*', 'certificates.verify'
        );
    @endphp

    @if($websiteSkin)
        <link rel="stylesheet" href="{{ asset('css/website-skins.css') }}">
    @endif
    @if($refinePublicFrame)
        <link rel="stylesheet" href="{{ asset('css/public-editorial-frame.css') }}?v=1">
    @endif
    @if($catalogHero)
        <link rel="stylesheet" href="{{ asset('css/public-catalog-hero.css') }}?v=1">
    @endif
    {{-- Explicitly opted-in discovery templates only; never load on protected learning details. --}}
    @if($__env->hasSection('ui17_cards') && !request()->routeIs('courses.show', 'assessments.show', 'public.exams.*', 'public.quizzes.*', 'specialized-exams.*', 'learning.exam.show'))
        <link rel="stylesheet" href="{{ asset('css/global-premium-cards.css') }}?v=1">
    @endif
    <link rel="stylesheet" href="{{ asset('css/platform-skin-consistency.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/public-control-palette.css') }}?v=1">
    {{-- UI.18: only public discovery/information surfaces; keep accepted home, detail and runner presentation. --}}
    @if(($refinePublicFrame || $catalogHero || $__env->hasSection('public_not_found')) && !request()->routeIs('home', 'articles.show', 'library.reader'))
        <link rel="stylesheet" href="{{ asset('css/public-surface-palette.css') }}?v=1">
    @endif
    {{-- UI.18.2: dark paint only for public detail and native shared sections. --}}
    @if($usePublicFrame && !request()->routeIs('home', 'library.reader', 'specialized-exams.attempts.*'))
        <link rel="stylesheet" href="{{ asset('css/public-dark-detail-palette.css') }}?v=1">
    @endif
</head>
@php
    $typography = \App\Support\Appearance::approved('typography');
    $fontClass = ['system'=>'font-sans','serif'=>'font-serif','mono'=>'font-mono'][$typography['font_style']];
    $scaleClass = ['compact'=>'text-sm','normal'=>'text-base','large'=>'text-lg'][$typography['text_scale']];
    // Match the runner's active-attempt condition; results and expired attempts get normal navigation.
    $assessmentFocus = request()->routeIs('guest-assessments.show', 'specialized-exams.attempts.show')
        && isset($attempt) && !$attempt->submitted_at && $attempt->expires_at->isFuture();
@endphp
<body @if($assessmentFocus) data-assessment-focus @endif @if($websiteSkin) data-website-skin="{{ $websiteSkin }}" @endif @if($usePublicFrame) data-public-frame @endif @if($refinePublicFrame) data-public-editorial-frame @endif @if($catalogHero) data-public-catalog-hero @endif class="public-layout {{ $fontClass }} {{ $scaleClass }} min-h-screen bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-lg focus:bg-white focus:px-4 focus:py-3 focus:text-slate-900">{{ __('ui.skip_content') }}</a>
    @include('partials.header')
    @include('partials.account-preview')
    <main @hasSection('learning-reading') data-learning-reader @endif id="main-content" class="min-h-[50vh]">
@hasSection('learning-reading') @include('partials.learning-reader-toolbar', ['hideReaderControls' => $assessmentPreview]) @endif
@yield('content')</main>
    @include('partials.footer')
    @unless($assessmentFocus)
        @include('partials.mobile-study-navigation')
    @endunless
</body>
</html>
