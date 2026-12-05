@extends('layouts.workspace')
@section('title','Review Page post')
@section('heading','Review Page post')
@push('workspace_styles')
    <link rel="stylesheet" href="{{ asset('css/social-publishing.css') }}?v=10">
    <script defer src="{{ asset('js/social-publishing-editor.js') }}?v=5"></script>
@endpush
@section('content')
<div class="sm-manager">
    <a class="sm-link" href="{{ route('admin.social-media.index') }}">← Social Media Manager</a>
    @include('workspace.admin.social-media.status')
    @if($post->status==='draft' && $post->batch_id)<a class="sm-button" href="{{ route('admin.social-media.batches.review',$post->batch_id) }}">Review all Pages</a>@endif
    <div class="sm-columns">
        <section class="sm-panel">
            <div class="sm-heading"><h2>Post details</h2><span>{{ ucfirst($post->status) }}</span></div>
            @if($post->status === 'draft')
                <form class="sm-form" method="post" action="{{ route('admin.social-media.posts.update',$post) }}">@csrf @method('PATCH')
                    @include('workspace.admin.social-media.editor', ['editorBody'=>old('body',$post->body), 'editorId'=>'review'])
                    <button class="sm-button" type="submit">Save draft changes</button>
                </form>
            @else
                <p class="sm-post-body">{{ $post->body }}</p>
                @if($post->remote_id)<p class="sm-muted">Provider post ID: {{ $post->remote_id }}</p>@endif
                @if($post->attempted_at)<p class="sm-muted">Attempted: {{ $post->attempted_at->copy()->timezone(config('social-publishing.timezone', 'Asia/Phnom_Penh'))->format('d M Y, H:i') }} (Cambodia time)</p>@endif
                @if($post->published_at)<p class="sm-muted">Published: {{ $post->published_at->copy()->timezone(config('social-publishing.timezone', 'Asia/Phnom_Penh'))->format('d M Y, H:i') }} (Cambodia time)</p>@endif
                @if(in_array($post->status,['publishing','uncertain','rejected'],true))<p class="sm-notice">Check the destination Page before creating another post. This attempt will not be retried automatically.</p>@endif
            @endif
            @if(in_array($post->status,['draft','published','cancelled'],true) && $post->page->connected())
                <form method="post" action="{{ route('admin.social-media.posts.duplicate',$post) }}" class="sm-form">@csrf
                    <button class="sm-button" type="submit">Duplicate as draft</button>
                </form>
            @endif
            @if($post->status === 'draft')
                <details class="sm-form"><summary>Delete draft</summary>
                    <form method="post" action="{{ route('admin.social-media.posts.destroy',$post) }}" class="sm-form">@csrf @method('DELETE')
                        <input type="hidden" name="revision" value="{{ $post->revision() }}">
                        <label class="sm-check"><input type="checkbox" name="confirm" value="1" required> Delete this unpublished draft.</label>
                        <button type="submit" class="sm-button">Delete draft</button>
                    </form>
                </details>
            @endif
            @if($post->video && config('social-publishing.enabled') && ($post->status==='processing' || ($post->status==='uncertain' && $post->page->provider==='facebook' && $post->remote_id)))
                <form method="post" action="{{ route('admin.social-media.posts.check-video',$post) }}" class="sm-form">@csrf
                    <button type="submit" class="sm-button">Check video status</button>
                </form>
            @endif
            @if($publishedUrl=$post->publishedUrl())
                <a class="sm-button" href="{{ $publishedUrl }}" target="_blank" rel="noopener noreferrer">View published post</a>
            @endif
        </section>
        <section class="sm-panel">
            <h2>Publication preview</h2>
            <div class="sm-preview">
                <div class="sm-page"><span class="sm-provider" data-provider="{{ $post->page->provider }}">{{ $post->page->provider === 'facebook' ? 'f' : 'in' }}</span><div class="sm-page-info"><strong>{{ $post->page->name }}</strong><small>{{ $post->page->destinationLabel() }} · Public</small></div></div>
                <p class="sm-post-body">{{ $post->body }}</p>
                @if($post->video)<video class="sm-video-preview" controls playsinline preload="metadata" src="{{ route('admin.social-media.posts.video',$post) }}"></video>@endif
                @if($post->photos)<div class="sm-preview-photos">@foreach($post->photos as $i=>$photo)<img src="{{ route('admin.social-media.posts.photo',[$post,$i]) }}" alt="Attached photo {{ $i+1 }}">@endforeach</div>@endif
            </div>
            <p class="sm-muted">Preview is approximate. The platform controls final appearance.</p>
            @if($post->status === 'draft' && $post->page->publishable() && config('social-publishing.enabled'))
                <form method="post" action="{{ route('admin.social-media.posts.publish',$post) }}" class="sm-form">@csrf
                    <input type="hidden" name="revision" value="{{ $post->revision() }}">
                    <label class="sm-check"><input type="checkbox" name="confirm" value="1" required> I confirm this exact saved post may be published publicly to {{ $post->page->name }}.</label>
                    @if(config('social-publishing.scheduler_enabled'))<label>Schedule (optional · Cambodia time)<input type="datetime-local" name="scheduled_at"><small>Leave empty to publish now.</small></label>@endif
                    <button class="sm-button sm-primary" type="submit">Publish / Schedule</button>
                </form>
            @elseif($post->status === 'processing')
                <p class="sm-notice">Video uploaded. Publication will continue when the provider confirms it is ready. You can check its status or cancel before publication begins.</p>
                <form method="post" action="{{ route('admin.social-media.posts.cancel',$post) }}">@csrf<button type="submit" class="sm-button">Cancel pending publication</button></form>
            @elseif($post->status === 'scheduled')
                <p class="sm-notice">Scheduled for {{ $post->scheduled_at->timezone(config('social-publishing.timezone'))->format('d M Y, H:i') }} (Cambodia time).</p>
                @if($post->scheduled_at->isFuture() && $post->page->publishable() && config('social-publishing.enabled') && config('social-publishing.scheduler_enabled'))
                    <details class="sm-form"><summary>Reschedule</summary>
                        <form method="post" action="{{ route('admin.social-media.posts.reschedule',$post) }}" class="sm-form">@csrf @method('PATCH')
                            <input type="hidden" name="revision" value="{{ $post->revision() }}">
                            <input type="hidden" name="previous_schedule" value="{{ $post->scheduled_at->timestamp }}">
                            <label>New date and time (Cambodia)<input type="datetime-local" name="scheduled_at" required value="{{ $post->scheduled_at->timezone(config('social-publishing.timezone'))->format('Y-m-d\TH:i') }}"></label>
                            <label class="sm-check"><input type="checkbox" name="confirm" value="1" required> Confirm new publication time.</label>
                            <button class="sm-button sm-primary" type="submit">Save new schedule</button>
                        </form>
                    </details>
                @endif
                <form method="post" action="{{ route('admin.social-media.posts.cancel',$post) }}">@csrf<button type="submit" class="sm-button">Cancel scheduled post</button></form>
            @elseif($post->status === 'draft')
                <p class="sm-notice">Publishing unavailable until enabled and the Page is connected.</p>
            @endif
        </section>
    </div>
</div>
@endsection
