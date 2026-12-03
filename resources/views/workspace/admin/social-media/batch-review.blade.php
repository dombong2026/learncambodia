@extends('layouts.workspace')
@section('title','Review all Pages')
@section('heading','Review all Pages')
@section('description','Review each destination before approving this group of drafts.')
@push('workspace_styles')
    <link rel="stylesheet" href="{{ asset('css/social-publishing.css') }}?v=2">
@endpush
@section('content')
<div class="sm-manager">
    <a class="sm-link" href="{{ route('admin.social-media.index',['status'=>'draft']) }}">← Drafts</a>
    @include('workspace.admin.social-media.status')
    <section class="sm-panel">
        <h2>{{ $posts->count() }} Page destinations</h2>
        <form method="post" action="{{ route('admin.social-media.batches.confirm',$batch) }}" class="sm-form">@csrf
            @foreach($posts as $post)
                <article class="sm-preview">
                    <div class="sm-page"><span class="sm-provider" data-provider="{{ $post->page->provider }}">{{ $post->page->provider==='facebook'?'f':'in' }}</span><div class="sm-page-info"><strong>{{ $post->page->name }}</strong><small>{{ ucfirst($post->page->provider) }} Page · {{ $post->page->connected()?'Connected':'Disconnected' }}</small></div></div>
                    <p class="sm-post-body">{{ $post->body }}</p>
                    @if($post->video)<video class="sm-video-preview" controls playsinline preload="metadata" src="{{ route('admin.social-media.posts.video',$post) }}"></video>@endif
                    @if($post->photos)<div class="sm-preview-photos">@foreach($post->photos as $i=>$photo)<img src="{{ route('admin.social-media.posts.photo',[$post,$i]) }}" alt="Attached photo {{ $i+1 }}">@endforeach</div>@endif
                    <a class="sm-link" href="{{ route('admin.social-media.posts.review',$post) }}">Edit this draft</a>
                    <input type="hidden" name="revisions[{{ $post->public_id }}]" value="{{ $post->revision() }}">
                </article>
            @endforeach
            @if(config('social-publishing.enabled') && config('social-publishing.scheduler_enabled') && $posts->every(fn($post)=>$post->page->connected()))
                <label>Schedule (optional · Cambodia time)<input type="datetime-local" name="scheduled_at"><small>Leave empty to queue for immediate processing by the scheduler.</small></label>
                <label class="sm-check"><input type="checkbox" name="confirm" value="1" required> I approve the exact saved content for public publication on all listed Pages.</label>
                <button class="sm-button sm-primary" type="submit">Confirm all Pages</button>
            @else
                <p class="sm-notice">Connect every destination and enable publishing and its scheduler before confirming all Pages. Drafts remain saved.</p>
            @endif
        </form>
    </section>
</div>
@endsection
