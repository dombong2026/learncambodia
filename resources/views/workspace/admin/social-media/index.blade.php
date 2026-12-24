@extends('layouts.workspace')
@php
    $sectionTitle = match($section) {
        'create'=>'Create Post','posts'=>'All Posts','calendar'=>'Content Calendar','destinations'=>'Connected Destinations',default=>'Social Media Manager',
    };
    $sectionDescription = match($section) {
        'create'=>'Compose, select destinations, attach media and review your post.',
        'posts'=>'Manage drafts, scheduled publications and publication history.',
        'calendar'=>'Review scheduled and published posts by date in Cambodia time.',
        'destinations'=>'Connect and manage authorized social destinations.',
        default=>'Manage your social publishing activity and connected destinations.',
    };
@endphp
@section('title', $sectionTitle)
@section('heading', $sectionTitle)
@section('description', $sectionDescription)
@push('workspace_styles')
    <link rel="stylesheet" href="{{ asset('css/social-publishing.css') }}?v=11">
    @if($section === 'create')
        <script defer src="{{ asset('js/social-publishing-composer.js') }}?v=5"></script>
        <script defer src="{{ asset('js/social-publishing-editor.js') }}?v=5"></script>
    @endif
@endpush
@section('heading_action')
    @if($section === 'create' && $pages->contains(fn($page)=>$page->connected()))
        <button type="submit" form="sm-create-post" class="sm-button sm-primary"><x-workspace-icon name="check" /> Save and review</button>
    @elseif($section === 'destinations')
        <a class="sm-button sm-primary" href="{{ route('admin.social-media.connect') }}"><x-workspace-icon name="link" /> Connect destination</a>
    @elseif($section !== 'create')
        <a class="sm-button sm-primary" href="{{ route('admin.social-media.create') }}"><x-workspace-icon name="pen-square" /> Create Post</a>
    @endif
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
    @if($section === 'overview')
    <section class="sm-summary" aria-label="Publication overview">
        @foreach(['draft'=>'Drafts','scheduled'=>'Scheduled','published'=>'Published','uncertain'=>'Unconfirmed','rejected'=>'Rejected'] as $key => $label)
            <a class="sm-stat" href="{{ route('admin.social-media.posts.index', $historyFilters + ['status'=>$key]) }}" @if($status === $key) aria-current="page" @endif>
                <span>{{ $label }}</span><strong>{{ $counts[$key] ?? 0 }}</strong>
            </a>
        @endforeach
    </section>
    @if(($counts['processing'] ?? 0)>0)<a class="sm-link" href="{{ route('admin.social-media.posts.index',$historyFilters + ['status'=>'processing']) }}">{{ $counts['processing'] }} video(s) processing</a>@endif
        <div class="sm-overview-links">
            <a class="sm-panel sm-shortcut" href="{{ route('admin.social-media.create') }}"><x-workspace-icon name="pen-square"/><strong>Create Post</strong><small>Compose and review a new update.</small></a>
            <a class="sm-panel sm-shortcut" href="{{ route('admin.social-media.calendar') }}"><x-workspace-icon name="calendar"/><strong>Content Calendar</strong><small>View scheduled and published posts.</small></a>
            <a class="sm-panel sm-shortcut" href="{{ route('admin.social-media.destinations') }}"><x-workspace-icon name="link"/><strong>Connected Destinations</strong><small>{{ $connectedPages->count() }} verified connection(s).</small></a>
        </div>
        @include('workspace.admin.social-media.history')
    @elseif($section === 'create')
        @include('workspace.admin.social-media.composer')
    @elseif($section === 'posts')
        @include('workspace.admin.social-media.history')
    @elseif($section === 'calendar')
        @include('workspace.admin.social-media.calendar')
    @elseif($section === 'destinations')
        @include('workspace.admin.social-media.destinations')
    @endif
</div>
@endsection
