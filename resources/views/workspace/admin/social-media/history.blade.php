<section class="sm-panel">

        <div class="sm-heading"><h2>{{ $section === 'overview' ? 'Recent posts' : ($status === 'scheduled' ? 'Publication queue' : 'Post history') }}</h2><a href="{{ route('admin.social-media.posts.index') }}" class="sm-link">All posts</a></div>
        @if($section === 'posts')
        <form method="get" action="{{ route('admin.social-media.posts.index') }}" class="sm-form sm-history-filters" aria-label="Filter post history">
            <label>Search posts<input type="search" name="post_search" maxlength="150" value="{{ $postSearch }}" placeholder="Search post content"></label>
            <label>Destination<select name="destination"><option value="">All destinations</option>@foreach($pages as $page)<option value="{{ $page->id }}" @selected($destination === $page->id)>{{ $page->name }} · {{ $page->destinationLabel() }}</option>@endforeach</select></label>
            <label>Status<select name="status">@foreach($statusOptions as $value=>$label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach</select></label>
            <div class="sm-filter-actions"><button class="sm-button sm-primary" type="submit">Filter</button><a class="sm-button" href="{{ route('admin.social-media.posts.index') }}">Reset</a></div>
        </form>
        <p class="sm-muted">{{ $posts->total() }} matching {{ \Illuminate\Support\Str::plural('post', $posts->total()) }}. @if($status === 'scheduled') Ordered by scheduled publication time. @endif Overview counts include all accessible posts.</p>
        @endif
        @forelse($posts as $post)
            <article class="sm-history">
                <div class="sm-page-info"><strong>{{ $post->page->name }} · {{ $post->page->destinationLabel() }}</strong><p>{{ \Illuminate\Support\Str::limit($post->body, 180) }}</p><small>{{ $post->created_at->copy()->timezone(config('social-publishing.timezone', 'Asia/Phnom_Penh'))->format('d M Y, H:i') }} (Cambodia time) · {{ ucfirst($post->status) }} @if($post->published_at) · Published {{ $post->published_at->copy()->timezone(config('social-publishing.timezone', 'Asia/Phnom_Penh'))->format('d M Y, H:i') }} (Cambodia time) @endif @if($post->scheduled_at) · {{ $post->scheduled_at->timezone(config('social-publishing.timezone'))->format('d M Y, H:i') }} (Cambodia) @endif</small></div>
                @if($post->status === 'scheduled' && $post->scheduled_at?->lt(now()->subMinutes(5)))
                    <span class="sm-queue-warning">Overdue · check scheduler</span>
                @endif
                @if($post->status==='draft' && $post->batch_id)<a class="sm-link" href="{{ route('admin.social-media.batches.review',$post->batch_id) }}">Review all Pages</a>@endif
                @if($publishedUrl=$post->publishedUrl())<a class="sm-link" href="{{ $publishedUrl }}" target="_blank" rel="noopener noreferrer">View published post</a>@endif
                <a class="sm-button" href="{{ route('admin.social-media.posts.review',$post) }}">{{ $post->status === 'draft' ? 'Review draft' : 'View details' }}</a>
            </article>
        @empty
            <p class="sm-muted">@if($postSearch !== '' || $destination !== null) No posts match the current filters. @else No posts {{ $status ? 'with this status' : 'yet' }}. @endif</p>
        @endforelse
        @if($section === 'posts')<x-student-library-pagination :items="$posts" />@endif
    </section>
