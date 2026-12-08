@extends('layouts.auth')
@section('title', __('auth.create_account'))
@section('auth_heading', app()->getLocale()==='en' ? \App\Support\Appearance::value('auth','register_heading') : __('auth.create_account'))
@section('auth_intro', __('auth.register_intro'))
@section('content')
<form method="POST" action="{{ route('register.store') }}" class="space-y-3.5">@csrf
    <x-auth-field id="register_name" name="name" icon="user-round" :label="__('auth.full_name')" autocomplete="name" :value="old('name')" :maxlength="255" :required="true" />
    <x-auth-field id="register_email" name="email" type="email" icon="mail" :label="__('auth.email')" autocomplete="email" :value="old('email')" :maxlength="255" :required="true" />
    <x-auth-field id="register_password" name="password" type="password" icon="lock" :label="__('auth.password')" autocomplete="new-password" :minlength="8" :required="true" />
    <x-auth-field id="register_password_confirmation" name="password_confirmation" type="password" icon="lock" :label="__('auth.confirm_password')" autocomplete="new-password" :minlength="8" :required="true" />
    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-transparent bg-transparent p-3 text-xs leading-5 text-slate-600 dark:text-slate-300" style="background:transparent;border-color:transparent;box-shadow:none">
        <input name="terms" type="checkbox" value="1" @checked(old('terms')) required class="mt-1 rounded border-slate-300">
        <span>{{ __('auth.accept_terms') }} <a href="{{ route('information.show','terms') }}" target="_blank" rel="noopener" class="font-bold text-[#0c4a89] underline dark:text-[#f2c778]">{{ $publishedPolicies['terms'] ?? __('auth.terms') }}</a> {{ __('auth.and') }} <a href="{{ route('information.show','privacy') }}" target="_blank" rel="noopener" class="font-bold text-[#0c4a89] underline dark:text-[#f2c778]">{{ $publishedPolicies['privacy'] ?? __('auth.privacy') }}</a>. @if(count($publishedPolicies) < 2)<span class="block text-[11px] text-amber-700 dark:text-amber-300">{{ __('auth.policy_draft') }}</span>@endif</span>
    </label>
    @error('terms')<p role="alert" class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>@enderror
    <button type="submit" class="auth-primary w-full rounded-xl bg-[#0c2d5b] px-5 py-3 text-sm font-black text-white transition hover:bg-[#19467c] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#dbad57]">{{ __('auth.create_account') }}</button>
</form>
@error('google')<p role="alert" class="mt-3 text-sm">{{ $message }}</p>@enderror
@include('auth.social-buttons')
<p class="mt-4 text-center text-xs leading-6 text-slate-600 dark:text-slate-300">{{ __('auth.have_account') }} <a href="{{ route('login', $authReturnTo ? ['next' => $authReturnTo] : []) }}" class="font-extrabold text-[#0c4a89] transition hover:underline dark:text-[#f2c778]">{{ __('auth.sign_in') }}</a></p>
@endsection
