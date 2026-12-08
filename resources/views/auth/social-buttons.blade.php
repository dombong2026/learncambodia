@if(session('social_auth_error'))
    <p role="alert" class="mt-3 text-sm">{{ session('social_auth_error') }}</p>
@endif
@php
    $enabledSocialProviders = array_filter(
        \App\Support\ManagedSocialAuth::PROVIDERS,
        static fn (string $provider): bool => \App\Support\ManagedSocialAuth::enabled(\App\Support\ManagedSocialAuth::settings($provider)),
        ARRAY_FILTER_USE_KEY
    );
    $socialHeading = match (app()->getLocale()) {
        'km' => 'ចូលដោយប្រើគណនីបណ្ដាញសង្គម',
        'zh' => '使用社交账户登录',
        default => 'Sign in with social account',
    };
@endphp
@if($enabledSocialProviders !== [])
    <section class="mt-3" aria-label="{{ $socialHeading }}">
        <div class="flex items-center gap-2 text-center text-xs font-semibold text-slate-600 dark:text-slate-300">
            <span aria-hidden="true" style="flex:1;height:1px;background:currentColor;opacity:.2"></span>
            <h2>{{ $socialHeading }}</h2>
            <span aria-hidden="true" style="flex:1;height:1px;background:currentColor;opacity:.2"></span>
        </div>
        <div data-auth-social-providers style="display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:0 4px;margin-top:4px">
            @foreach($enabledSocialProviders as $provider => $label)
                @php
                    $destination = $authReturnTo ? ['next' => $authReturnTo] : [];
                    $href = $provider === 'google'
                        ? route('social.google.start', $destination)
                        : route('social.provider.start', $destination + ['provider' => $provider]);
                @endphp
                <a href="{{ $href }}" aria-label="Continue with {{ $label }}" class="inline-flex items-center justify-center rounded-xl text-center text-sm font-semibold bg-transparent hover:underline underline-offset-4" style="background:transparent;border-color:transparent;box-shadow:none;min-height:44px;padding:6px 8px;gap:7px;white-space:nowrap">
                    @if($provider === 'google')
                        {{-- Google G artwork from the approved Sign in with Google branding asset. --}}
                        <span class="auth-google-mark" aria-hidden="true">
                            <svg width="20" height="20" viewBox="10 10 20 20" focusable="false">
                                <path d="M29.6 20.2273C29.6 19.5182 29.5364 18.8364 29.4182 18.1818H20V22.05H25.3818C25.15 23.3 24.4455 24.3591 23.3864 25.0682V27.5773H26.6182C28.5091 25.8364 29.6 23.2727 29.6 20.2273Z" fill="#4285F4"/>
                                <path d="M20 30C22.7 30 24.9636 29.1045 26.6181 27.5773L23.3863 25.0682C22.4909 25.6682 21.3454 26.0227 20 26.0227C17.3954 26.0227 15.1909 24.2636 14.4045 21.9H11.0636V24.4909C12.7091 27.7591 16.0909 30 20 30Z" fill="#34A853"/>
                                <path d="M14.4045 21.9C14.2045 21.3 14.0909 20.6591 14.0909 20C14.0909 19.3409 14.2045 18.7 14.4045 18.1V15.5091H11.0636C10.3864 16.8591 10 18.3864 10 20C10 21.6136 10.3864 23.1409 11.0636 24.4909L14.4045 21.9Z" fill="#FBBC04"/>
                                <path d="M20 13.9773C21.4681 13.9773 22.7863 14.4818 23.8227 15.4727L26.6909 12.6045C24.9591 10.9909 22.6954 10 20 10C16.0909 10 12.7091 12.2409 11.0636 15.5091L14.4045 18.1C15.1909 15.7364 17.3954 13.9773 20 13.9773Z" fill="#E94235"/>
                            </svg>
                        </span>
                    @elseif($provider === 'facebook')
                        <svg width="20" height="20" viewBox="0 0 24 24" class="shrink-0" aria-hidden="true" focusable="false">
                            <circle cx="12" cy="12" r="12" fill="#0866FF"/>
                            <path fill="#fff" d="M13.6 22v-9h3l.45-3.5H13.6V7.3c0-1 .28-1.7 1.75-1.7h1.87V2.46A25 25 0 0 0 14.49 2C11.8 2 10 3.64 10 6.66V9.5H7V13h3v9z"/>
                        </svg>
                    @elseif($provider === 'linkedin')
                        <svg width="20" height="20" viewBox="0 0 24 24" class="shrink-0" aria-hidden="true" focusable="false">
                            <rect width="24" height="24" rx="3" fill="#0A66C2"/>
                            <path fill="#fff" d="M6.5 8.4a1.8 1.8 0 1 1 0-3.6 1.8 1.8 0 0 1 0 3.6ZM5 10h3v9H5zm5 0h2.9v1.25h.04a3.2 3.2 0 0 1 2.88-1.58c3.08 0 3.65 2.02 3.65 4.65V19h-3.02v-4.15c0-1-.02-2.28-1.4-2.28-1.4 0-1.62 1.09-1.62 2.21V19H10z"/>
                        </svg>
                    @elseif($provider === 'github')
                        <svg width="20" height="20" viewBox="0 0 24 24" class="shrink-0" fill="currentColor" aria-hidden="true" focusable="false">
                            <path d="M12 .75a11.25 11.25 0 0 0-3.56 21.92c.56.1.77-.24.77-.54v-2.1c-3.13.68-3.79-1.33-3.79-1.33-.51-1.3-1.25-1.65-1.25-1.65-1.03-.7.08-.69.08-.69 1.13.08 1.72 1.16 1.72 1.16 1.01 1.72 2.64 1.22 3.29.93.1-.73.4-1.22.72-1.5-2.5-.29-5.13-1.25-5.13-5.56 0-1.23.44-2.24 1.16-3.03-.12-.28-.5-1.43.11-2.98 0 0 .95-.3 3.09 1.16a10.72 10.72 0 0 1 5.62 0c2.14-1.45 3.08-1.16 3.08-1.16.62 1.55.24 2.7.12 2.98.72.79 1.16 1.8 1.16 3.03 0 4.32-2.63 5.27-5.14 5.55.4.35.76 1.04.76 2.1v3.09c0 .3.2.65.77.54A11.25 11.25 0 0 0 12 .75Z"/>
                        </svg>
                    @endif
                    <span><span class="sr-only">Continue with </span>{{ $label }}</span>
                </a>
            @endforeach
        </div>
    </section>
@endif
