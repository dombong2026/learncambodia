@extends('layouts.workspace')
@section('title','Select Pages')
@section('heading','Select Pages')
@section('description','Connect only the Pages you want to publish to.')
@push('workspace_styles')
    <link rel="stylesheet" href="{{ asset('css/social-publishing.css') }}?v=2">
@endpush
@section('content')
<div class="sm-manager">
    <a class="sm-link" href="{{ route('admin.social-media.connect') }}">Back to connections</a>
    @include('workspace.admin.social-media.status')
    <section class="sm-panel">
        <h2>{{ $provider==='linkedin-member' ? 'LinkedIn personal profile' : ucfirst($provider).' Pages' }}</h2>
        <p class="sm-muted">{{ $provider==='linkedin-member' ? 'Confirm your own profile. Only you can use it.' : 'Choose up to ten authorized Pages.' }} This does not publish any content.</p>
        <form method="post" action="{{ route('admin.social-media.oauth.save') }}" class="sm-form">@csrf
            <fieldset class="sm-destinations"><legend>Available Pages</legend>
                @foreach($pages as $page)
                    <label class="sm-check"><input type="checkbox" name="page_ids[]" value="{{ $page['id'] }}"> {{ $page['name'] }}</label>
                @endforeach
            </fieldset>
            <button class="sm-button sm-primary" type="submit">{{ $provider==='linkedin-member' ? 'Connect my profile' : 'Connect selected Pages' }}</button>
        </form>
    </section>
</div>
@endsection
