@props(['source' => null, 'title' => 'PDF document', 'auto' => false, 'dynamic' => false, 'expires' => null])
@once
    <link rel="stylesheet" href="{{ asset('css/shared-pdf-reader.css') }}?v=1">
    <script type="module" src="{{ asset('js/shared-pdf-reader.js') }}?v=1"></script>
@endonce
<lc-pdf-reader class="lc-shared-pdf" data-pdf-root="{{ asset('library-pdf/6.5.438') }}/"
    @if($source) data-source="{{ $source }}" @endif
    @if($expires) data-expires="{{ $expires }}" @endif
    @if($auto || $dynamic) data-auto @endif @if($dynamic) hidden @endif>
    @unless($dynamic || $auto)
        <button type="button" data-pdf-open class="lc-pdf-button">Read PDF · {{ $title }}</button>
    @endunless
    <div data-pdf-panel hidden>
        <div class="lc-pdf-toolbar" role="toolbar" aria-label="PDF reader controls">
            <div data-pdf-controls hidden>
                <button type="button" data-pdf-prev aria-label="Previous page">‹</button>
                <span data-pdf-page aria-live="polite"></span>
                <button type="button" data-pdf-next aria-label="Next page">›</button>
                <button type="button" data-pdf-minus aria-label="Zoom out">−</button>
                <span data-pdf-zoom>100%</span>
                <button type="button" data-pdf-plus aria-label="Zoom in">+</button>
                <button type="button" data-pdf-fit>Fit width</button>
            </div>
            <a data-pdf-native target="_blank" rel="noopener noreferrer">Open PDF</a>
            @unless($dynamic)<button type="button" data-pdf-close>Close reader</button>@endunless
        </div>
        <p data-pdf-status role="status" aria-live="polite">Opening PDF…</p>
        <div data-pdf-stage hidden tabindex="0" aria-label="{{ $title }}"><canvas></canvas><div class="sr-only" data-pdf-text></div></div>
        <iframe data-pdf-fallback hidden title="{{ $title }}" loading="lazy"></iframe>
    </div>
    @if($source)<noscript><a href="{{ $source }}" target="_blank" rel="noopener noreferrer">Open PDF · {{ $title }}</a></noscript>@endif
</lc-pdf-reader>
