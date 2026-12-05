@extends('layouts.workspace')
@section('title','Connect a social Page')
@section('heading','Connect a social Page')
@section('description','Connect authorized Pages. Sign-in integrations remain separate.')
@push('workspace_styles')
    <link rel="stylesheet" href="{{ asset('css/social-publishing.css') }}?v=2">
@endpush
@section('content')
<div class="sm-manager">
    <a class="sm-link" href="{{ route('admin.social-media.index') }}">← Social Media Manager</a>
    @include('workspace.admin.social-media.status')
    <div class="sm-columns">
        <section class="sm-panel">
            @php
                $requestedProvider = request()->query('provider');
                $requestedPage = request()->query('page_id');
                $reconnect = in_array($requestedProvider,['facebook','linkedin'],true) && is_string($requestedPage) && preg_match('/\A[1-9][0-9]{0,29}\z/',$requestedPage);
            @endphp
            <h2>{{ $reconnect ? 'Reconnect a Page' : 'Connect a Page' }}</h2>
            @if($reconnect)<p class="sm-muted">Reconnect the same Page to renew its authorization without removing its drafts or publication history.</p>@endif
            @php($native = collect(['facebook','linkedin','linkedin-member'])->filter(fn ($provider) => \App\Support\SocialPageOAuth::available($provider)))
            <div class="sm-connect-options">
            @foreach($native as $provider)
                <form method="post" action="{{ route('admin.social-media.oauth.start',$provider) }}" class="sm-form">@csrf
                    <button class="sm-button" type="submit"><span class="sm-provider" data-provider="{{ $provider }}" aria-hidden="true">{{ $provider === 'facebook' ? 'f' : 'in' }}</span> {{ $provider==='linkedin-member' ? 'Connect LinkedIn personal profile' : ($reconnect && $provider===$requestedProvider ? 'Reconnect with ' : 'Connect with ').ucfirst($provider) }}</button>
                </form>
            @endforeach
            </div>
            @if($native->isEmpty())
                <p class="sm-muted">Native connection is not configured. Ask your administrator to configure Page OAuth, or use an approved publishing access token below.</p>
            @endif
            @if(!\App\Support\SocialPageOAuth::available('facebook'))<p class="sm-muted">Facebook native authorization requires a configured Page OAuth app and callback URL. Manual Page access tokens do not use the OAuth callback.</p>@endif
            <section class="sm-form">
                <h3>Discover Facebook Pages</h3>
                <p class="sm-muted">Generate a User Access Token in Meta Graph API Explorer using your authorized app. Request pages_show_list, pages_read_engagement and pages_manage_posts. Select which discovered Pages to connect. The user token is not retained; only selected Page tokens are stored encrypted.</p>
                <a class="sm-link" href="https://developers.facebook.com/tools/explorer/" target="_blank" rel="noopener noreferrer">Open Graph API Explorer</a>
                <form method="post" action="{{ route('admin.social-media.facebook.discover') }}" class="sm-form" autocomplete="off">@csrf
                    <label>Temporary User Access Token<input type="password" name="password" required maxlength="8192" autocomplete="new-password"><small>Use a valid User Access Token, not an App Secret or Page token. Expired tokens must be renewed.</small></label>
                    <button type="submit" class="sm-button sm-primary">Discover Pages</button>
                </form>
            </section>
            <details @if($reconnect && $requestedProvider==='linkedin') open @endif>
            <summary>Manual Page connection</summary>
            <p class="sm-muted">Verify Page ownership and access using a publishing token.</p>
            <form method="post" action="{{ route('admin.social-media.pages.store') }}" class="sm-form" autocomplete="off">@csrf
                <label>Platform<select name="provider" required><option value="facebook" @selected($reconnect && $requestedProvider==='facebook')>Facebook Page</option><option value="linkedin" @selected($reconnect && $requestedProvider==='linkedin')>LinkedIn organization Page</option></select></label>
                <label>Numeric Page or organization ID<input name="page_id" value="{{ $reconnect ? $requestedPage : '' }}" inputmode="numeric" pattern="[1-9][0-9]{0,29}" required maxlength="30"></label>
                <label>Publishing access token<input name="password" type="password" required autocomplete="new-password" maxlength="8192"><small>Use an OAuth access token, not a client ID or client secret. Stored encrypted. Never displayed again.</small></label>
                <button class="sm-button sm-primary" type="submit">Verify and connect Page</button>
            </form>
            </details>
        </section>
        <aside class="sm-panel">
            <h2>Required permissions</h2>
            <h3>Facebook Pages</h3><p class="sm-muted">A Page access token with pages_manage_posts, pages_read_engagement and pages_show_list. The token must resolve to the selected Page.</p>
            <h3>LinkedIn personal profile</h3><p class="sm-muted">Connect your own profile using Share on LinkedIn (openid, profile, w_member_social). Text and links only. Only the connecting administrator may use it. @if(!\App\Support\SocialPageOAuth::available('linkedin-member')) Personal profile OAuth is not configured. @endif</p>
            <h3>LinkedIn Pages</h3><p class="sm-muted">An approved organization publishing integration with rw_organization_admin and w_organization_social, organization access verification and a supported administrator role.</p>
            <p class="sm-muted">Connect multiple authorized Pages. Select up to 10 Pages per OAuth connection or publishing batch. Renew expired credentials by reconnecting the same Page. No Facebook personal profiles, groups, ads or direct messages are supported.</p>
        </aside>
    </div>
</div>
@endsection
