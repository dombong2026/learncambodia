@props(['title', 'entry' => null, 'icon' => 'book-open', 'label', 'catalogUrl', 'summary' => null, 'links' => [], 'articleMode' => false])
@once
    @push('public_styles')
        <link rel="stylesheet" href="{{ asset('css/public-detail-layout.css') }}?v=15">
        <script src="{{ asset('js/public-detail-layout.js') }}?v=7" defer></script>
    @endpush
@endonce
<section class="lc-detail-page{{ $articleMode ? ' lc-detail-page--article' : ' lc-detail-page--learning' }}" data-public-detail-layout>
    @php
        $hasCover = $entry && match ($entry->featured_kind) {
            'image', 'video' => (bool) $entry->featuredMedia,
            'youtube' => preg_match('/^[A-Za-z0-9_-]{11}$/D', $entry->featured_value ?? '') === 1,
            'color' => preg_match('/^#[a-f0-9]{6}$/D', $entry->featured_value ?? '') === 1,
            default => false,
        };
    @endphp
    <div class="lc-detail-shell">
        <div id="detail-introduction" class="lc-detail-intro min-w-0">
            <nav aria-label="{{ __('detail.breadcrumb') }}" class="lc-detail-breadcrumb">
                <a href="{{ $catalogUrl }}">{{ $label }}</a>
                <span aria-hidden="true"> / </span>
                <span aria-current="page">{{ $title }}</span>
            </nav>
            <div class="flex items-center gap-2" data-detail-heading data-detail-wrap>
                <h1 dir="auto" class="detail-title min-w-0 flex-1 text-2xl font-black leading-tight text-[#0c2e5b] sm:text-3xl lg:text-4xl dark:text-white" title="{{ $title }}"><span>{{ $title }}</span></h1>
                <button type="button" class="detail-title-toggle shrink-0 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-bold dark:border-slate-500"
                    data-detail-title-toggle data-pause-label="{{ __('detail.pause_title') }}" data-play-label="{{ __('detail.play_title') }}"
                    aria-label="{{ __('detail.pause_title') }}" title="{{ __('detail.pause_title') }}" hidden>
                    <svg class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                        <path data-detail-pause d="M4 3h3v10H4zM9 3h3v10H9z"/>
                        <path data-detail-play d="m5 3 8 5-8 5z" hidden/>
                    </svg>
                </button>
            </div>
            @if(filled($summary))
                <p class="lc-detail-summary" dir="auto">{{ $summary }}</p>
            @endif
            @isset($meta)
                <ul class="detail-meta lc-detail-meta mt-4 flex flex-wrap gap-x-3 gap-y-2 text-xs font-semibold">{{ $meta }}</ul>
            @endisset
            <a class="lc-detail-mobile-jump" href="#detail-actions">{{ __('detail.view_page_actions') }}</a>
        </div>
        <aside class="lc-detail-rail min-w-0" aria-label="{{ $label }}">
            <div class="lc-detail-card">
                @unless($articleMode)
                    @if($hasCover)
                <div class="detail-cover mt-4">
                    <x-editorial-featured-media :entry="$entry"/>
                </div>
            @elseif($icon)
                <div class="detail-cover-placeholder mt-4 rounded-2xl px-5 text-center text-white">
                    <x-workspace-icon :name="$icon" class="h-11 w-11 text-[#f2c674] sm:h-14 sm:w-14"/>
                    <span class="text-sm font-bold">{{ $label }}</span>
                </div>
            @endif
                @endunless


            <div id="detail-actions" tabindex="-1" class="lc-detail-action rounded-2xl bg-[#0d305f] p-5 text-white sm:p-6">
                {{ $rail }}
                @if(!$articleMode && isset($sidebar))
                    <div class="lc-learning-support" data-learning-support>{{ $sidebar }}</div>
                @endif
                @if(!$articleMode)
                    <div class="lc-store-utilities">
                        @isset($utilities)
                            {{ $utilities }}
                        @else
                            <div class="lc-store-utility-row">
                                <x-public-share :url="url()->current()" :title="$title" />
                                <x-learning-ask />
                            </div>
                        @endisset
                    </div>
                @elseif(isset($utilities))
                    <div class="lc-store-utilities">{{ $utilities }}</div>
                @endif
            </div>
            </div>
            @if($articleMode && isset($sidebar))
                <div class="lc-detail-sidebar">{{ $sidebar }}</div>
            @endif
        </aside>
        <div class="lc-detail-body min-w-0{{ $articleMode ? ' space-y-6' : ' lc-learning-main' }}" @unless($articleMode)data-learning-main @endunless>
            @if($articleMode && $hasCover)
                <div class="detail-cover lc-article-featured" data-article-featured>
                    <x-editorial-featured-media :entry="$entry"/>
                </div>
            @endif
            @if($articleMode && count($links))
                <nav class="lc-detail-nav" aria-label="{{ __('detail.section_navigation') }}">
                    @foreach($links as $anchor => $caption)
                        <a href="#{{ $anchor }}">{{ $caption }}</a>
                    @endforeach
                </nav>
            @endif
            {{ $slot }}
        </div>
    </div>
    @unless($articleMode)
        @guest
            @if(\App\Support\ReadingReturn::onPage(request()))
                <x-learning-auth-dialog />
            @endif
        @endguest
    @endunless
</section>
