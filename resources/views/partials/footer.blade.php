<footer class="border-t border-slate-800 bg-slate-950 text-slate-200">
    <div data-footer-columns class="mx-auto grid max-w-7xl grid-cols-2 gap-x-5 gap-y-10 px-4 py-12 sm:gap-x-8 sm:px-6 md:grid-cols-4 lg:gap-x-10 lg:px-8">
        <div><h2 class="mb-5 text-base font-bold text-white"><x-brand-logo surface="dark" height="h-8" imageClass="max-w-[195px]" /></h2>
            @if($tagline = \App\Support\PlatformBranding::text('tagline'))
                <p class="mb-5 text-sm leading-relaxed text-slate-300">{{ $tagline }}</p>
            @endif
            <ul class="space-y-3 text-sm text-slate-400">
            <li><a class="hover:text-white" href="{{ route('information.direct', ['page' => \App\Http\Controllers\InformationController::DIRECT['about'], 'lang' => app()->getLocale()]) }}">{{ __('site_footer.about') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('instructors.index', ['lang' => app()->getLocale()]) }}">{{ __('site_footer.instructors') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('articles.index', ['lang' => app()->getLocale()]) }}">{{ __('frontend.articles') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('information.direct', ['page' => \App\Http\Controllers\InformationController::DIRECT['careers'], 'lang' => app()->getLocale()]) }}">{{ __('site_footer.careers') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('information.direct', ['page' => \App\Http\Controllers\InformationController::DIRECT['partners'], 'lang' => app()->getLocale()]) }}">{{ __('site_footer.partners') }}</a></li>
        </ul></div>
        <div><h2 class="mb-5 text-base font-bold text-white">{{ __('site_footer.english') }}</h2><ul class="space-y-3 text-sm text-slate-400">
            <li><a class="hover:text-white" href="{{ route('cefr.index', ['lang' => app()->getLocale()]) }}#A1">{{ __('site_footer.beginner') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('cefr.index', ['lang' => app()->getLocale()]) }}#B1">{{ __('site_footer.intermediate') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('cefr.index', ['lang' => app()->getLocale()]) }}#C1">{{ __('site_footer.advanced') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'Business English']) }}">{{ __('site_footer.business') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'EAP']) }}">{{ __('site_footer.academic') }}</a></li>
        </ul></div>
        <div><h2 class="mb-5 text-base font-bold text-white">{{ __('site_footer.exams') }}</h2><ul class="space-y-3 text-sm text-slate-400">
            <li><a class="hover:text-white" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'IELTS']) }}">{{ __('site_footer.ielts') }}</a></li>
            <li><a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'TOEFL']) }}">TOEFL</a> <span aria-hidden="true">&amp;</span> <a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'TOEIC']) }}">TOEIC</a></li>
            <li><a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'PTE']) }}">PTE</a> <span aria-hidden="true">&amp;</span> <a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'DET']) }}">Duolingo (DET)</a></li>
            <li><a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'TEFL']) }}">TEFL</a> <span aria-hidden="true">&amp;</span> <a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'TESOL']) }}">TESOL</a></li>
            <li><a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'CELTA']) }}">CELTA</a> <span aria-hidden="true">&amp;</span> <a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['lang' => app()->getLocale(), 'q'=>'TKT']) }}">TKT</a></li>
        </ul></div>
        <div><h2 class="mb-5 text-base font-bold text-white">{{ __('site_footer.support') }}</h2><ul class="space-y-3 text-sm text-slate-400">
            <li><a class="hover:text-white" href="{{ route('information.direct', ['page' => \App\Http\Controllers\InformationController::DIRECT['placement'], 'lang' => app()->getLocale()]) }}">{{ __('site_footer.placement') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('information.direct', ['page' => \App\Http\Controllers\InformationController::DIRECT['scores'], 'lang' => app()->getLocale()]) }}">{{ __('site_footer.scores') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('information.direct', ['page' => \App\Http\Controllers\InformationController::DIRECT['faq'], 'lang' => app()->getLocale()]) }}">{{ __('site_footer.faq') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('information.direct', ['page' => \App\Http\Controllers\InformationController::DIRECT['contact'], 'lang' => app()->getLocale()]) }}">{{ __('site_footer.contact') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('certificates.verify', ['lang' => app()->getLocale()]) }}">{{ __('certificate_verification.title') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('policies.index', ['lang' => app()->getLocale()]) }}">{{ __('site_footer.policies') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('information.direct', ['page' => \App\Http\Controllers\InformationController::DIRECT['privacy'], 'lang' => app()->getLocale()]) }}">{{ __('site_footer.privacy') }}</a> <span aria-hidden="true">&amp;</span> <a class="hover:text-white" href="{{ route('information.direct', ['page' => \App\Http\Controllers\InformationController::DIRECT['terms'], 'lang' => app()->getLocale()]) }}">{{ __('site_footer.terms') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('information.direct', ['page' => 'report-an-issue', 'lang' => app()->getLocale()]) }}">{{ __('bugs.report') }}</a></li>
        </ul></div>
    </div>
    @php
        // Real social sharing actions, not unverified brand profiles. Share the
        // public homepage only, never a visitor's URL with private query data.
        $homeUrl = route('home', ['lang' => app()->getLocale()]);
        $shareHome = rawurlencode($homeUrl);
        $shareText = rawurlencode('LearnCambodia — '.$homeUrl);
    @endphp
    <div data-footer-bottom class="mx-auto flex max-w-7xl flex-col gap-5 border-t border-slate-800 px-4 py-5 text-xs text-slate-400 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
        <p class="leading-6">© {{ date('Y') }} {{ \App\Support\PlatformBranding::name() }}. All Rights Reserved.</p>
        <nav data-footer-social aria-label="Share LearnCambodia" class="flex shrink-0 items-center gap-2">
            <a href="https://www.facebook.com/sharer/sharer.php?u={{ $shareHome }}" target="_blank" rel="noopener noreferrer nofollow" aria-label="Share LearnCambodia on Facebook" title="Share on Facebook" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border-0 bg-transparent text-slate-300 transition duration-200 ease-out hover:-translate-y-0.5 hover:text-amber-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400 motion-reduce:transform-none motion-reduce:transition-none">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor" aria-hidden="true" focusable="false"><path d="M13.75 21v-7.8h2.7l.4-3.25h-3.1V7.9c0-.93.25-1.56 1.58-1.56H17V3.43A21 21 0 0 0 14.54 3c-2.45 0-4.13 1.5-4.13 4.27v2.68H7.7v3.25h2.71V21z"/></svg>
            </a>
            <a href="https://twitter.com/intent/tweet?url={{ $shareHome }}" target="_blank" rel="noopener noreferrer nofollow" aria-label="Share LearnCambodia on X" title="Share on X" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border-0 bg-transparent text-slate-300 transition duration-200 ease-out hover:-translate-y-0.5 hover:text-amber-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400 motion-reduce:transform-none motion-reduce:transition-none">
                <svg viewBox="0 0 24 24" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="m4 3 16 18M20 3 4 21M4 3h5M15 21h5"/></svg>
            </a>
            <a href="https://t.me/share/url?url={{ $shareHome }}&amp;text=LearnCambodia" target="_blank" rel="noopener noreferrer nofollow" aria-label="Share LearnCambodia on Telegram" title="Share on Telegram" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border-0 bg-transparent text-slate-300 transition duration-200 ease-out hover:-translate-y-0.5 hover:text-amber-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400 motion-reduce:transform-none motion-reduce:transition-none">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M22 3 2 11l7.3 2.5L12 21l4-5.4L22 3Z"/><path d="M9.3 13.5 22 3"/></svg>
            </a>
            <a href="https://api.whatsapp.com/send?text={{ $shareText }}" target="_blank" rel="noopener noreferrer nofollow" aria-label="Share LearnCambodia on WhatsApp" title="Share on WhatsApp" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border-0 bg-transparent text-slate-300 transition duration-200 ease-out hover:-translate-y-0.5 hover:text-amber-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400 motion-reduce:transform-none motion-reduce:transition-none">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20.4 11.6a8.4 8.4 0 0 1-12.2 7.5L3 21l1.8-5.1a8.4 8.4 0 1 1 15.6-4.3Z"/><path d="M8.8 8c-.3.2-.9 1-.7 1.9.4 2.1 3.6 5 5.7 5.4.8.2 1.7-.3 2-.7l-2-1.2-.9.9a8.9 8.9 0 0 1-3.1-3l.8-.8L8.8 8Z"/></svg>
            </a>
        </nav>
    </div>
</footer>
