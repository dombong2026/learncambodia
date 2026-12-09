@extends('layouts.public')
@section('title', __('frontend.global_search_heading'))
@section('ui17_cards', 'enabled')
@push('public_styles')
    <link rel="stylesheet" href="{{ asset('css/article-directory.css') }}?v=20261121-2">
    <link rel="stylesheet" href="{{ asset('css/catalog-card-grid.css') }}">
@endpush

@section('content')
<x-learning-section id="public-search" :title="__('frontend.global_search_heading')" tone="white">
    <form method="GET" action="{{ route('public.search') }}" role="search" class="mb-8 flex flex-wrap gap-3">
        <input type="hidden" name="lang" value="{{ app()->getLocale() }}">
        <label for="public-search-query" class="sr-only">{{ __('frontend.global_search_label') }}</label>
        <input id="public-search-query" name="q" type="search" maxlength="200" value="{{ $search }}" placeholder="{{ __('frontend.global_search_placeholder') }}" class="min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-900">
        <button type="submit" class="rounded-xl bg-blue-700 px-5 py-3 font-semibold text-white">{{ __('pages.search') }}</button>
    </form>
    @foreach($groups as $group)
        <section class="mb-10" aria-labelledby="search-{{ $group['kind'] }}">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h2 id="search-{{ $group['kind'] }}" class="text-xl font-bold">{{ __('frontend.'.$group['label']) }} ({{ $group['total'] }})</h2>
                <a href="{{ route($group['route'], ['q' => $search, 'lang' => app()->getLocale()]) }}" class="font-semibold">{{ __('pages.view_all') }} <x-workspace-icon name="external-link" class="lc-link-arrow" /></a>
            </div>
            <div class="ui17-grid {{ in_array($group['kind'], ['exam', 'quiz'], true) ? 'assessment-catalog-grid' : '' }}" data-public-search-grid="{{ $group['kind'] }}">
                @forelse($group['items'] as $item)
                    @if($group['kind'] === 'course')
                        <x-public-course-card :course="$item" :home-card="true" :show-corner-icon="false" />
                    @elseif($group['kind'] === 'article')
                        <x-article-directory-card :article="$item" />
                    @else
                        <x-learning-card :href="$item->publicUrl()" :title="$item->title" :icon="null"
                            :image="$item->featured_kind === 'image' && $item->featuredMedia ? route('editor-media.show', $item->featuredMedia) : null"
                            :image-alt="$item->featured_alt ?? ''" :eyebrow="$item->type?->name"
                             :meta="$item->time_limit.' min'" :action="__('frontend.global_search_view_'.$group['kind'])" />
                    @endif
                @empty
                    <p class="col-span-full">{{ __('frontend.global_search_empty_'.$group['kind']) }}</p>
                @endforelse
            </div>
        </section>
    @endforeach
</x-learning-section>
@endsection
