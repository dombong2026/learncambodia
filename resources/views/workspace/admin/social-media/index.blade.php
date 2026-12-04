@extends('layouts.workspace')
@section('title', 'Social Media Manager')
@section('heading', 'Social Media Manager')
@section('description', 'Create and publish updates to authorized social destinations.')
@push('workspace_styles')
    <link rel="stylesheet" href="{{ asset('css/social-publishing.css') }}?v=5">
    <script defer src="{{ asset('js/social-publishing-composer.js') }}?v=1"></script>
    <script defer src="{{ asset('js/social-publishing-editor.js') }}?v=1"></script>
@endpush
@section('heading_action')
    <a class="sm-button sm-primary" href="{{ route('admin.social-media.connect') }}"><x-workspace-icon name="link" /> Connect destination</a>
@endsection
@section('content')
<div class="sm-manager">
    @include('workspace.admin.social-media.status')
    @php
        $historyFilters = array_filter(['post_search'=>$postSearch, 'destination'=>$destination], fn ($value) => $value !== null && $value !== '');
        $connectedPages = $pages->filter(fn ($page) => $page->connected());
        $defaultDestinations = $connectedPages->count() === 1 && $connectedPages->first()->provider !== 'linkedin-member' && !session()->hasOldInput()
            ? [$connectedPages->first()->id] : [];
        $statusOptions = [''=>'All statuses','draft'=>'Drafts','scheduled'=>'Scheduled','processing'=>'Processing','publishing'=>'Publishing','published'=>'Published','uncertain'=>'Unconfirmed','rejected'=>'Rejected','cancelled'=>'Cancelled'];
    @endphp
    <nav class="sm-actions" aria-label="Social media views">
        <a class="sm-button" href="{{ route('admin.social-media.index') }}">Composer and history</a>
        <a class="sm-button" href="{{ route('admin.social-media.index', array_filter(['calendar'=>'month','destination'=>$destination])) }}" @if($calendar) aria-current="page" @endif>Content calendar</a>
    </nav>
    <section class="sm-summary" aria-label="Publication overview">
        @foreach(['draft'=>'Drafts','scheduled'=>'Scheduled','published'=>'Published','uncertain'=>'Unconfirmed','rejected'=>'Rejected'] as $key => $label)
            <a class="sm-stat" href="{{ route('admin.social-media.index', $historyFilters + ['status'=>$key]) }}" @if($status === $key) aria-current="page" @endif>
                <span>{{ $label }}</span><strong>{{ $counts[$key] ?? 0 }}</strong>
            </a>
        @endforeach
    </section>
    @if(($counts['processing'] ?? 0)>0)<a class="sm-link" href="{{ route('admin.social-media.index',$historyFilters + ['status'=>'processing']) }}">{{ $counts['processing'] }} video(s) processing</a>@endif
    <div class="sm-columns">
        <section class="sm-panel">
            <div class="sm-heading"><h2>Compose post</h2><span>{{ $pages->contains(fn($page)=>$page->provider==='linkedin-member') ? 'Pages and profiles' : 'Social publishing' }}</span></div>
            <p class="sm-muted">Write an update, insert learning content links, add supported media, then review your destinations.</p>
            @if($connectedPages->isNotEmpty())
                <form method="post" enctype="multipart/form-data" action="{{ route('admin.social-media.posts.store') }}" class="sm-form" data-sm-composer>@csrf
                    <fieldset class="sm-destinations"><legend>Publish to destinations</legend>
                        @foreach($connectedPages as $page)
                            <label class="sm-check"><input type="checkbox" name="page_ids[]" value="{{ $page->id }}" @checked(in_array($page->id, (array)old('page_ids',$defaultDestinations)))> {{ $page->destinationLabel() }} · {{ $page->name }}</label>
                        @endforeach
                    </fieldset>
                    <details><summary>Post templates and hashtag groups</summary>
                        <p class="sm-muted">Insert editable starter text or hashtags. Existing content is retained.</p>
                        <div class="sm-template-actions">
                            <button type="button" class="sm-button" data-sm-insert="New learning opportunity! Explore our courses and start learning today. https://learncambodia.com">Course announcement</button>
                            <button type="button" class="sm-button" data-sm-insert="Ready to test your knowledge? Try our practice quizzes and examinations. https://learncambodia.com">Quiz or exam announcement</button>
                            <button type="button" class="sm-button" data-sm-insert="Learning tip: Set a small, achievable study goal and practice consistently.">Learning tip</button>
                            <button type="button" class="sm-button" data-sm-insert="#LearnCambodia #Education #OnlineLearning #Cambodia">Education hashtags</button>
                            <button type="button" class="sm-button" data-sm-insert="#LearnEnglish #EnglishLearning #StudyTips">English hashtags</button>
                        </div>
                    </details>
                    @include('workspace.admin.social-media.editor', ['editorBody'=>old('body',''), 'editorId'=>'compose'])
                    <small data-sm-compose-notice role="status"></small>
                    @if($pages->contains(fn($page)=>$page->provider==='linkedin-member'))<p class="sm-muted">LinkedIn personal profiles currently accept text and links only; do not select media with that destination.</p>@endif
                    <label>Photos (optional)<input type="file" name="photos[]" accept="image/jpeg,image/png" multiple><small>Up to four JPEG or PNG photos, 5 MB each, including Media Library selections.</small></label>
                    @if($media->isNotEmpty())
                        <details><summary>Choose from Media Library</summary><div class="sm-media-grid">
                            @foreach($media as $image)
                                <label class="sm-media-choice"><img src="{{ route('editor-media.show',$image) }}" alt="" loading="lazy"><span><input type="checkbox" name="media_ids[]" value="{{ $image->id }}"> {{ $image->original_name }}</span></label>
                            @endforeach
                        </div></details>
                    @endif
                    <label>Video (optional)<input type="file" name="video" accept="video/mp4"><small>One MP4 up to 20 MB, instead of photos.</small></label>
                    @if($videos->isNotEmpty())
                        <label>Or select a video from Media Library<select name="video_media_id"><option value="">No video selected</option>@foreach($videos as $clip)<option value="{{ $clip->id }}" @selected((string)old('video_media_id') === (string)$clip->id)>{{ $clip->original_name }}</option>@endforeach</select></label>
                    @endif
                    <div class="sm-attachment-preview" data-sm-attachments aria-label="Selected attachments"></div>
                    <small data-sm-media-notice role="status"></small>
                    <div class="sm-actions"><small>Maximum 3,000 characters. Nothing is sent when saving a draft.</small><button type="submit" class="sm-button sm-primary">Save and review</button></div>
                </form>
            @else
                <div class="sm-empty">Connect an authorized Page to start composing.<a href="{{ route('admin.social-media.connect') }}" class="sm-button">Connect Page</a></div>
            @endif
        </section>
        <section class="sm-panel">
            <div class="sm-heading"><h2>Connected destinations</h2><a href="{{ route('admin.social-media.connect') }}" class="sm-link">Manage connections</a></div>
            @forelse($pages as $page)
                <div class="sm-page">
                    <span class="sm-provider" data-provider="{{ $page->provider }}" aria-label="{{ $page->destinationLabel() }}">{{ $page->provider === 'facebook' ? 'f' : 'in' }}</span>
                    <div class="sm-page-info"><strong>{{ $page->name }}</strong><small>{{ $page->destinationLabel() }} @if($page->provider!=='linkedin-member') · {{ $page->page_id }} @endif</small><small>{{ $page->connected() ? 'Verified connection' : ($page->token_expires_at?->isPast() ? 'Connection expired' : 'Disconnected') }}</small></div>
                    @if($page->connected())
                        <div class="sm-connection-health">
                            <small>Last verified: {{ $page->verified_at->copy()->timezone(config('social-publishing.timezone'))->format('d M Y, H:i') }} (Cambodia)</small>
                            @if($page->token_expires_at)
                                <small>Token expiry: {{ $page->token_expires_at->copy()->timezone(config('social-publishing.timezone'))->format('d M Y, H:i') }} (Cambodia)</small>
                                @if($page->token_expires_at->lte(now()->addDays(7)))<span class="sm-queue-warning">Expires within 7 days · reconnect soon</span>@endif
                            @else
                                <small>Token expiry unknown · provider verification required at delivery</small>
                            @endif
                        </div>
                        <form action="{{ route('admin.social-media.pages.disconnect',$page) }}" method="post">@csrf @method('DELETE')
                            <button type="submit" class="sm-button">Disconnect</button>
                        </form>
                    @else
                        <a class="sm-link" href="{{ route('admin.social-media.connect') }}">Reconnect</a>
                    @endif
                </div>
            @empty
                <p class="sm-muted">No Pages connected. Connect a Page or your LinkedIn personal profile.</p>
            @endforelse
        </section>
    </div>
    @if($calendar)
        @include('workspace.admin.social-media.calendar')
    @endif
    <section class="sm-panel">

        <div class="sm-heading"><h2>{{ $status === 'scheduled' ? 'Publication queue' : 'Post history' }}</h2><a href="{{ route('admin.social-media.index') }}" class="sm-link">All posts</a></div>
        <form method="get" action="{{ route('admin.social-media.index') }}" class="sm-form sm-history-filters" aria-label="Filter post history">
            <label>Search posts<input type="search" name="post_search" maxlength="150" value="{{ $postSearch }}" placeholder="Search post content"></label>
            <label>Destination<select name="destination"><option value="">All destinations</option>@foreach($pages as $page)<option value="{{ $page->id }}" @selected($destination === $page->id)>{{ $page->name }} · {{ $page->destinationLabel() }}</option>@endforeach</select></label>
            <label>Status<select name="status">@foreach($statusOptions as $value=>$label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach</select></label>
            <div class="sm-filter-actions"><button class="sm-button sm-primary" type="submit">Filter</button><a class="sm-button" href="{{ route('admin.social-media.index') }}">Reset</a></div>
        </form>
        <p class="sm-muted">{{ $posts->total() }} matching {{ \Illuminate\Support\Str::plural('post', $posts->total()) }}. @if($status === 'scheduled') Ordered by scheduled publication time. @endif Overview counts include all accessible posts.</p>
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
        <x-student-library-pagination :items="$posts" />
    </section>
</div>
@endsection
