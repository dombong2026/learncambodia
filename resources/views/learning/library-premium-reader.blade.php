@php($groups = ($tracks ?? collect())->groupBy('lesson'))
<section class="lc-library lc-book-reader" data-book-reader data-source="{{ $source }}"
    data-pdf-root="{{ asset('library-pdf/6.5.438') }}/" data-expires="{{ $accessUntil ?? '' }}"
    @if(!empty($readingKey)) data-reading-key="{{ $readingKey }}" data-initial-page="{{ $initialPage ?? '' }}" @endif>
    <header class="lc-book-toolbar">
        <a href="{{ $back }}" class="lc-book-back" aria-label="Back to item">←</a>
        <h1>{{ $item->title }}</h1>
        <div class="lc-book-controls" role="toolbar" aria-label="PDF controls">
            <button type="button" data-prev aria-label="Previous page" disabled>‹</button>
            <label class="sr-only" for="book-page">Page number</label><input id="book-page" data-page type="number" min="1" value="1" disabled>
            <span data-total> / —</span><button type="button" data-next aria-label="Next page" disabled>›</button>
            <button type="button" data-minus aria-label="Zoom out" disabled>−</button><output data-zoom>100%</output>
            <button type="button" data-plus aria-label="Zoom in" disabled>+</button>
            <button type="button" data-fit="width" disabled>Fit width</button><button type="button" data-fit="page" disabled>Fit page</button>
            <button type="button" data-full aria-pressed="false">Full screen</button>
            @if(!empty($readingKey))
                <button type="button" data-bookmark aria-pressed="false" aria-label="Bookmark current page" title="Bookmark current page" disabled>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4h12v16l-6-4-6 4z"/></svg>
                </button>
            @endif
            <button type="button" data-contents aria-expanded="true" aria-controls="book-contents">Hide contents</button>
            @if($download)<a href="{{ $download }}" data-download>Download PDF</a>@endif
        </div>
    </header>
    <div class="lc-book-workspace">
        <aside class="lc-book-sidebar" id="book-contents">
            <h2>Contents</h2>
            <nav aria-label="PDF chapters" data-chapters>
                @foreach($item->reader_sections ?? [] as $section)
                    <button type="button" data-jump="{{ $section['page'] }}">{{ $section['title'] }} <small>{{ $section['page'] }}</small></button>
                @endforeach
            </nav>
            @if(!empty($readingKey))
                <section class="lc-book-personal" aria-label="Personal page bookmarks">
                    <h2>My bookmarks</h2>
                    <p data-bookmark-note role="status">Saved on this browser only.</p>
                    <nav aria-label="Personal page bookmarks" data-personal-bookmarks></nav>
                </section>
            @endif
            @foreach($groups as $lesson => $lessonTracks)
                <details class="lc-book-lesson" @if($loop->first) open @endif>
                    <summary><span>Lesson {{ str_pad($lesson, 2, '0', STR_PAD_LEFT) }}</span><small>{{ $lessonTracks->count() }} {{ Str::plural('track', $lessonTracks->count()) }}</small></summary>
                    @foreach($lessonTracks as $track)
                        <button type="button" data-track="{{ route($trackRoute, [$item, $track]) }}" data-track-title="Lesson {{ str_pad($lesson, 2, '0', STR_PAD_LEFT) }} · {{ $track->title }}">▷ {{ $track->title }}</button>
                    @endforeach
                </details>
            @endforeach
        </aside>
        <div role="region" class="lc-book-stage" data-stage tabindex="0" aria-label="PDF reading area">
            <p data-status role="status">Opening PDF…</p>
            <div data-pages></div>
        </div>
    </div>
    @if($groups->isNotEmpty())
        <footer class="lc-book-player" data-player>
            <strong data-track-label>Select an audio track</strong>
            <button type="button" data-track-prev aria-label="Previous track">‹</button>
            <button type="button" data-track-next aria-label="Next track">›</button>
            <label>Speed <select data-speed><option value=".75">0.75×</option><option value="1" selected>1×</option><option value="1.25">1.25×</option><option value="1.5">1.5×</option><option value="2">2×</option></select></label>
            <button type="button" data-repeat aria-pressed="false">Repeat</button>
            <audio data-audio controls preload="none" controlsList="nodownload" aria-label="Lesson audio"></audio>
            <span role="status" data-audio-status></span>
        </footer>
    @endif
    <noscript><p>Enable JavaScript to read this document online.</p></noscript>
</section>
<script type="module" src="{{ asset('js/library-premium-reader.js') }}?v=2"></script>
