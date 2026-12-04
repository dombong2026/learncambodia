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
            <h2>Connect a Page</h2>
            @php($native = collect(['facebook','linkedin','linkedin-member'])->filter(fn ($provider) => \App\Support\SocialPageOAuth::available($provider)))
            <div class="sm-connect-options">
            @foreach($native as $provider)
                <form method="post" action="{{ route('admin.social-media.oauth.start',$provider) }}" class="sm-form">@csrf
                    <button class="sm-button" type="submit"><span class="sm-provider" data-provider="{{ $provider }}" aria-hidden="true">{{ $provider === 'facebook' ? 'f' : 'in' }}</span> {{ $provider==='linkedin-member' ? 'Connect LinkedIn personal profile' : 'Connect with '.ucfirst($provider) }}</button>
                </form>
            @endforeach
            </div>
            @if($native->isEmpty())
                <p class="sm-muted">Native connection is not configured. Ask your administrator to configure Page OAuth, or use an approved publishing access token below.</p>
            @endif
            <details @if($native->isEmpty()) open @endif>
            <summary>Manual Page connection</summary>
            <p class="sm-muted">Verify Page ownership and access using a publishing token.</p>
            <form method="post" action="{{ route('admin.social-media.pages.store') }}" class="sm-form" autocomplete="off">@csrf
                <label>Platform<select name="provider" required><option value="facebook">Facebook Page</option><option value="linkedin">LinkedIn organization Page</option></select></label>
                <label>Numeric Page or organization ID<input name="page_id" inputmode="numeric" pattern="[1-9][0-9]{0,29}" required maxlength="30"></label>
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
