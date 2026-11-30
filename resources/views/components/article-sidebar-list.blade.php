@props(['heading', 'items', 'kind', 'category' => null])
<section class="lc-editorial-list" data-article-list="{{ $kind }}" @if($kind === 'related') data-article-related @else data-article-category @endif aria-labelledby="article-list-{{ $kind }}">
    <h2 id="article-list-{{ $kind }}">{{ $heading }}</h2>
    @if($kind === 'category' && $category)
        <a class="lc-editorial-category" href="{{ route('articles.index', ['category' => $category->slug, 'lang' => app()->getLocale()]) }}">{{ $category->name }}</a>
    @endif
        <ol role="list">
            @foreach($items as $entry)
                <li>
                    <a href="{{ route('articles.show', ['article' => $entry->getRouteKey(), 'lang' => app()->getLocale()]) }}">
                        <span class="lc-editorial-number" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <span dir="auto">{{ $entry->title }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    @if($items->isEmpty())
        <p>{{ __('detail.article_list_empty') }}</p>
    @endif
    <a class="lc-editorial-directory" href="{{ route('articles.index', ['lang' => app()->getLocale()]) }}">{{ __('detail.browse_articles') }}</a>
</section>
