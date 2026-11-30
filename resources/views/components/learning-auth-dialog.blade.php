@php
    $authReturnTo = \App\Support\ReadingReturn::onPage(request());
    $publishedPolicies = \App\Models\ContentEntry::publishedLegalPolicies();
    $reopen = $errors->any() && old('detail_auth_return') === $authReturnTo && in_array(old('detail_auth_mode'), ['login','register'], true) ? old('detail_auth_mode') : '';
@endphp
<dialog class="lc-learning-auth-dialog" data-learning-auth-dialog data-reopen="{{ $reopen }}" aria-labelledby="lc-auth-title">
    <div class="lc-auth-inner">
        <div class="lc-auth-header">
            <h2 id="lc-auth-title">{{ __('auth.account_access') }}</h2>
            <button type="button" class="lc-auth-close" data-auth-close aria-label="{{ __('detail.auth_close') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></button>
        </div>
        <p class="text-sm">{{ __('detail.auth_continue') }}</p>
        <div class="lc-auth-modes" role="group" aria-label="{{ __('auth.account_access') }}">
            <button type="button" data-auth-mode="login" aria-pressed="true">{{ __('auth.sign_in') }}</button>
            <button type="button" data-auth-mode="register" aria-pressed="false">{{ __('auth.create_account') }}</button>
        </div>
        @if($reopen)
            <div class="lc-auth-errors" role="alert"><p>{{ __('auth.review_errors') }}</p><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <form method="post" action="{{ route('login.store') }}" class="lc-auth-form" data-auth-form="login">
            @csrf
            <input type="hidden" name="detail_auth_mode" value="login">
            <input type="hidden" name="detail_auth_return" value="{{ $authReturnTo }}">
            <label>{{ __('auth.email') }}<input type="email" name="email" autocomplete="email" maxlength="255" required value="{{ old('email') }}"></label>
            <label>{{ __('auth.password') }}<input type="password" name="password" autocomplete="current-password" required></label>
            <label class="lc-auth-check"><input type="checkbox" name="remember" value="1"><span>{{ __('auth.remember') }}</span></label>
            <a href="{{ route('password.request') }}">{{ __('auth.forgot_password') }}</a>
            <button type="submit" class="lc-auth-submit">{{ __('auth.sign_in') }}</button>
        </form>
        <form method="post" action="{{ route('register.store') }}" class="lc-auth-form" data-auth-form="register" hidden>
            @csrf
            <input type="hidden" name="detail_auth_mode" value="register">
            <input type="hidden" name="detail_auth_return" value="{{ $authReturnTo }}">
            <label>{{ __('auth.full_name') }}<input name="name" autocomplete="name" maxlength="255" required value="{{ old('name') }}"></label>
            <label>{{ __('auth.email') }}<input type="email" name="email" autocomplete="email" maxlength="255" required value="{{ old('email') }}"></label>
            <label>{{ __('auth.password') }}<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
            <label>{{ __('auth.confirm_password') }}<input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required></label>
            <label class="lc-auth-check"><input name="terms" type="checkbox" value="1" required @checked(old('terms'))><span>{{ __('auth.accept_terms') }} <a href="{{ route('information.show','terms') }}" target="_blank" rel="noopener">{{ $publishedPolicies['terms'] ?? __('auth.terms') }}</a> {{ __('auth.and') }} <a href="{{ route('information.show','privacy') }}" target="_blank" rel="noopener">{{ $publishedPolicies['privacy'] ?? __('auth.privacy') }}</a>. @if(count($publishedPolicies)<2){{ __('auth.policy_draft') }}@endif</span></label>
            <button type="submit" class="lc-auth-submit">{{ __('auth.create_account') }}</button>
        </form>
        <div class="lc-auth-social">@include('auth.social-buttons', ['authReturnTo'=>$authReturnTo])</div>
        <a class="lc-auth-fallback" href="{{ \App\Support\ReadingReturn::authUrl(request(),'login') }}">{{ __('detail.auth_full_page') }}</a>
    </div>
</dialog>
