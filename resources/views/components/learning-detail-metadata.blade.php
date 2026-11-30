@props(['record', 'kind'])

<div class="{{ $kind === 'article' ? 'grid gap-4 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' : 'lc-detail-main-group' }}">
    <section @if($kind !== 'article') data-main-section="requirement" @endif class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#152e50]">
        <h2 class="text-lg font-bold text-[#12355e] dark:text-white">{{ __('detail.requirement') }}</h2>
        @if($kind === 'article')
            <p class="mt-2 whitespace-pre-line break-words text-sm leading-6 text-slate-700 dark:text-slate-200">{{ filled($record->public_requirement) ? $record->public_requirement : __('detail.article_requirement') }}</p>
        @else
            @php($requirements = preg_split('/\R/u', filled($record->public_requirement) ? $record->public_requirement : __('detail.'.$kind.'_requirement')) ?: [])
            <ul class="lc-premium-checklist" data-requirement-checklist>
                @foreach($requirements as $requirement)
                    @if(filled($requirement))<li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg><span>{{ preg_replace('/^\s*[•◦▪‣●-]\s*/u', '', trim($requirement)) }}</span></li>@endif
                @endforeach
                @if($kind === 'course' && filled($record->cefr_level))
                    <li><svg class="lc-shield-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.5 20 6v6c0 5-3.5 8.3-8 9.5C7.5 20.3 4 17 4 12V6z"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg><span>{{ __('detail.suggested_level', ['level' => $record->cefr_level]) }}</span></li>
                @endif
            </ul>
        @endif
    </section>
    @if($kind === 'article')
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-[#152e50]">
        <h2 class="text-lg font-bold text-[#12355e] dark:text-white">{{ __('detail.'.$kind.'_language') }}</h2>
        <p class="mt-2 break-words text-sm leading-6 text-slate-700 dark:text-slate-200">{{ filled($record->content_language) ? $record->content_language : __('detail.language_unspecified') }}</p>
    </section>
    @endif
</div>
