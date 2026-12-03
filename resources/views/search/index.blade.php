@extends('layouts.public')
@section('title', __('ui.search'))
@section('ui17_cards', 'enabled')

@section('content')
<x-learning-section id="public-search" :title="__('ui.search')" tone="white">
    <form method="GET" action="{{ route('public.search') }}" role="search" class="mb-8 flex flex-wrap gap-3">
        <input type="hidden" name="lang" value="{{ app()->getLocale() }}">
        <label for="public-search-query" class="sr-only">{{ __('ui.search') }}</label>
        <input id="public-search-query" name="q" type="search" maxlength="200" value="{{ $search }}" placeholder="{{ __('ui.search') }}" class="min-w-0 flex-1 rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-900">
        <button type="submit" class="rounded-xl bg-blue-700 px-5 py-3 font-semibold text-white">{{ __('pages.search') }}</button>
    </form>
    @foreach($groups as $group)
        <section class="mb-10" aria-labelledby="search-{{ $group['kind'] }}">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h2 id="search-{{ $group['kind'] }}" class="text-xl font-bold">{{ __('frontend.'.$group['label']) }} ({{ $group['total'] }})</h2>
                <a href="{{ route($group['route'], ['q' => $search, 'lang' => app()->getLocale()]) }}" class="font-semibold">{{ __('pages.view_all') }} <x-workspace-icon name="external-link" class="lc-link-arrow" /></a>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @forelse($group['items'] as $item)
                    @if($group['kind'] === 'course')
                        <x-public-course-card :course="$item" />
                    @elseif($group['kind'] === 'article')
                        <x-article-directory-card :article="$item" />
                    @else
                        <x-learning-card :href="$item->publicUrl()" :title="$item->title" :icon="null"
                            :image="$item->featured_kind === 'image' && $item->featuredMedia ? route('editor-media.show', $item->featuredMedia) : null"
                            :image-alt="$item->featured_alt ?? ''" :eyebrow="$item->type?->name"
                            :meta="$item->time_limit.' min'" :action="__('pages.view_all')" />
                    @endif
                @empty
                    <p class="col-span-full">{{ __('assessment_catalog.no_matches') }}</p>
                @endforelse
            </div>
        </section>
    @endforeach
</x-learning-section>
@endsection
