@props(['record', 'kind'])
<section class="lc-store-language" data-detail-language>
    <h3>{{ __('detail.'.$kind.'_language') }}</h3>
    <p><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg><span>{{ filled($record->content_language) ? $record->content_language : __('detail.language_unspecified') }}</span></p>
</section>
