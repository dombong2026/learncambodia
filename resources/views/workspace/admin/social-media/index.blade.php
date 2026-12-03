@extends('layouts.workspace')
@section('title', 'Social Media Manager')
@section('heading', 'Social Media Manager')
@section('description', 'Create and publish updates to authorized Facebook and LinkedIn Pages only.')
@push('workspace_styles')
    <link rel="stylesheet" href="{{ asset('css/social-publishing.css') }}?v=1">
@endpush
@section('heading_action')
    <a class="sm-button sm-primary" href="{{ route('admin.social-media.connect') }}"><x-workspace-icon name="link" /> Connect Page</a>
@endsection
@section('content')
<div class="sm-manager">
    @include('workspace.admin.social-media.status')
    <section class="sm-summary" aria-label="Publication overview">
        @foreach(['draft'=>'Drafts','published'=>'Published','publishing'=>'In progress','uncertain'=>'Unconfirmed','rejected'=>'Rejected'] as $key => $label)
            <a class="sm-stat" href="{{ route('admin.social-media.index', ['status'=>$key]) }}" @if($status === $key) aria-current="page" @endif>
                <span>{{ $label }}</span><strong>{{ $counts[$key] ?? 0 }}</strong>
            </a>
        @endforeach
    </section>
    <div class="sm-columns">
        <section class="sm-panel">
            <div class="sm-heading"><h2>Compose post</h2><span>Page only</span></div>
            <p class="sm-muted">Write a text update or include a link in the message. Review the destination before publishing.</p>
            @if($pages->contains(fn ($page) => $page->connected()))
                <form method="post" action="{{ route('admin.social-media.posts.store') }}" class="sm-form">@csrf
                    <label>Publish to Page
                        <select name="page_id" required>
                            @foreach($pages->filter(fn ($page) => $page->connected()) as $page)
                                <option value="{{ $page->id }}" @selected((string)old('page_id') === (string)$page->id)>{{ ucfirst($page->provider) }} · {{ $page->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Post content<textarea name="body" rows="8" maxlength="3000" required placeholder="Share a LearnCambodia update…">{{ old('body') }}</textarea></label>
                    <div class="sm-actions"><small>Maximum 3,000 characters. Nothing is sent when saving a draft.</small><button type="submit" class="sm-button sm-primary">Save and review</button></div>
                </form>
            @else
                <div class="sm-empty">Connect an authorized Page to start composing.<a href="{{ route('admin.social-media.connect') }}" class="sm-button">Connect Page</a></div>
            @endif
        </section>
        <section class="sm-panel">
            <div class="sm-heading"><h2>Connected Pages</h2><a href="{{ route('admin.social-media.connect') }}" class="sm-link">Manage connections</a></div>
            @forelse($pages as $page)
                <div class="sm-page">
                    <span class="sm-provider" aria-label="{{ ucfirst($page->provider) }}">{{ $page->provider === 'facebook' ? 'f' : 'in' }}</span>
                    <div class="sm-page-info"><strong>{{ $page->name }}</strong><small>{{ ucfirst($page->provider) }} Page · {{ $page->page_id }}</small><small>{{ $page->connected() ? 'Verified connection' : 'Disconnected' }}</small></div>
                    @if($page->connected())
                        <form action="{{ route('admin.social-media.pages.disconnect',$page) }}" method="post">@csrf @method('DELETE')
                            <button type="submit" class="sm-button">Disconnect</button>
                        </form>
                    @else
                        <a class="sm-link" href="{{ route('admin.social-media.connect') }}">Reconnect</a>
                    @endif
                </div>
            @empty
                <p class="sm-muted">No Pages connected. Personal profiles are not supported.</p>
            @endforelse
        </section>
    </div>
    <section class="sm-panel">
        <div class="sm-heading"><h2>Post history</h2><a href="{{ route('admin.social-media.index') }}" class="sm-link">All posts</a></div>
        @forelse($posts as $post)
            <article class="sm-history">
                <div class="sm-page-info"><strong>{{ $post->page->name }} · {{ ucfirst($post->page->provider) }}</strong><p>{{ \Illuminate\Support\Str::limit($post->body, 180) }}</p><small>{{ $post->created_at->format('d M Y, H:i') }} · {{ ucfirst($post->status) }}</small></div>
                <a class="sm-button" href="{{ route('admin.social-media.posts.review',$post) }}">{{ $post->status === 'draft' ? 'Review draft' : 'View details' }}</a>
            </article>
        @empty
            <p class="sm-muted">No posts {{ $status ? 'with this status' : 'yet' }}.</p>
        @endforelse
        <x-student-library-pagination :items="$posts" />
    </section>
</div>
@endsection
