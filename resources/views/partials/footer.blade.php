<footer class="public-site-footer border-t border-slate-800 bg-slate-950 text-slate-200">
    {{-- Decorative heritage artwork: no links, no external assets, no accessible duplicate content. --}}
    @if(is_file(public_path('css/footer-angkor-photo-v2.css')) && is_file(public_path('images/heritage/angkor-wat-ambralina-9b34b81e.jpg')))
    <link rel="stylesheet" href="{{ asset('css/footer-angkor-photo-v2.css') }}">
    {{-- Actual photograph: Ambralina, Angkor wat 2025 reflet.jpg, CC0 1.0.
         https://commons.wikimedia.org/wiki/File:Angkor_wat_2025_reflet.jpg --}}
    <img data-footer-heritage aria-hidden="true" alt="" class="lc-footer-heritage lc-footer-heritage-photo"
         src="{{ asset('images/heritage/angkor-wat-ambralina-9b34b81e.jpg') }}"
         width="2048" height="1542" loading="lazy" decoding="async" draggable="false">
    @else
    <svg data-footer-heritage aria-hidden="true" focusable="false" class="lc-footer-heritage" viewBox="0 0 1200 370" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMax meet">
        <defs>
            <linearGradient id="lc-aw-stone" x1="0" y1="0" x2="0" y2="1"><stop stop-color="currentColor" stop-opacity=".72"/><stop offset="1" stop-color="currentColor" stop-opacity=".22"/></linearGradient>
            <radialGradient id="lc-aw-halo"><stop stop-color="currentColor" stop-opacity=".19"/><stop offset="1" stop-color="currentColor" stop-opacity="0"/></radialGradient>
            <linearGradient id="lc-aw-water" x1="0" y1="0" x2="0" y2="1"><stop stop-color="white" stop-opacity=".44"/><stop offset="1" stop-color="white" stop-opacity="0"/></linearGradient>
            <mask id="lc-aw-reflection-mask" maskUnits="userSpaceOnUse" x="0" y="303" width="1200" height="67"><rect x="0" y="303" width="1200" height="67" fill="url(#lc-aw-water)"/></mask>
            <g id="lc-aw-tower">
  <path fill="url(#lc-aw-stone)" stroke="currentColor" stroke-opacity=".42" stroke-width="1" d="M-49 0H49V-12H42V-24H35L32-41H39V-49H31L27-62H33V-70H25L21-82H27V-90H19L15-101H21V-109H13L10-119H14V-126H7L5-135H-5L-7-126H-14V-119H-10L-13-109H-21V-101H-15L-19-90H-27V-82H-21L-25-70H-33V-62H-27L-31-49H-39V-41H-32L-35-24H-42V-12H-49Z"/>
  <path d="M-38-19H38M-32-43H32M-26-64H26M-20-84H20M-14-103H14M-8-121H8" fill="none" stroke="currentColor" stroke-opacity=".72" stroke-width="2"/>
  <path d="M-21-2V-31L0-48 21-31V-2M-13-2V-27L0-38 13-27V-2M-4-3V-20H4V-3" fill="none" stroke="currentColor" stroke-width="2.5" stroke-opacity=".7"/>
  <path d="M0-135V-48M-16-91L0-101 16-91M-22-70L0-84 22-70M-28-49L0-64 28-49" stroke="currentColor" stroke-opacity=".22" fill="none"/>
</g>
            <g id="lc-aw-palm" fill="currentColor">
 <path d="M-3 0Q-8-48 2-91L5-90Q-1-42 5 0Z"/>
 <path d="M3-89Q-35-109-52-77Q-22-89 3-89Q-45-88-49-52Q-28-78 3-89Q-24-119-36-120Q-8-115 3-89Q-12-128 7-134Q13-113 3-89Q30-126 44-108Q22-110 3-89Q52-105 60-78Q28-91 3-89Q47-89 46-54Q29-77 3-89Q22-84 22-55Q10-73 3-89Z"/>
</g>
            <g id="lc-aw-temple">
<g opacity=".36"><use href="#lc-aw-palm" transform="translate(113 289) scale(1.04)"/><use href="#lc-aw-palm" transform="translate(190 290) scale(.63)"/><use href="#lc-aw-palm" transform="translate(1087 289) scale(1.04)"/><use href="#lc-aw-palm" transform="translate(1010 290) scale(.63)"/><path fill="currentColor" d="M0 291v-22q19-19 36 0 20-29 42 0 27-17 40 0 26-23 48 0 20-16 40 2l35 20zm1200 0v-22q-19-19-36 0-20-29-42 0-27-17-40 0-26-23-48 0-20-16-40 2l-35 20z"/></g>
<g opacity=".65"><use href="#lc-aw-tower" transform="translate(413 239) scale(.73 1.03)"/><use href="#lc-aw-tower" transform="translate(787 239) scale(.73 1.03)"/></g>
<use href="#lc-aw-tower" transform="translate(488 236) scale(.97 1.39)"/><use href="#lc-aw-tower" transform="translate(712 236) scale(.97 1.39)"/><use href="#lc-aw-tower" transform="translate(600 234) scale(1.25 1.65)"/>
<g fill="url(#lc-aw-stone)" stroke="currentColor" stroke-opacity=".44" stroke-width="1.2"><path d="M237 281v-37h27v-13h45v-13h110v9h111v-12h140v12h111v-9h110v13h45v13h27v37z"/><path d="M219 285h762v8H219zM201 293h798v5H201zM181 298h838v5H181z"/><path d="M257 233h686v9H257zM278 271h644v10H278z"/><path d="M550 280v-52l50-38 50 38v52zM568 280v-44l32-25 32 25v44z"/></g>
<g fill="currentColor" opacity=".48"><path d="M294 243v27h10v-27z"/><path d="M320 243v27h10v-27z"/><path d="M346 243v27h10v-27z"/><path d="M372 243v27h10v-27z"/><path d="M398 243v27h10v-27z"/><path d="M424 243v27h10v-27z"/><path d="M450 243v27h10v-27z"/><path d="M476 243v27h10v-27z"/><path d="M502 243v27h10v-27z"/><path d="M528 243v27h10v-27z"/><path d="M554 243v27h10v-27z"/><path d="M580 243v27h10v-27z"/><path d="M606 243v27h10v-27z"/><path d="M632 243v27h10v-27z"/><path d="M658 243v27h10v-27z"/><path d="M684 243v27h10v-27z"/><path d="M710 243v27h10v-27z"/><path d="M736 243v27h10v-27z"/><path d="M762 243v27h10v-27z"/><path d="M788 243v27h10v-27z"/><path d="M814 243v27h10v-27z"/><path d="M840 243v27h10v-27z"/><path d="M866 243v27h10v-27z"/><path d="M892 243v27h10v-27z"/><path d="M584 280v-39l16-14 16 14v39z"/></g>
<g fill="none" stroke="currentColor" stroke-opacity=".36"><path d="M280 246h640M280 274h640M239 282h722M534 284h132M524 289h152M510 294h180M495 300h210"/></g>
</g>
        </defs>
        <ellipse cx="600" cy="227" rx="390" ry="133" fill="url(#lc-aw-halo)" class="lc-footer-heritage-halo"/>
        <use href="#lc-aw-temple"/>
        <g mask="url(#lc-aw-reflection-mask)"><use href="#lc-aw-temple" transform="translate(0 606) scale(1 -1)"/></g>
        <g stroke="currentColor" opacity=".22" fill="none"><path d="M100 306H1100M210 314H990M320 328H880M405 340H795M480 351H720"/></g>
    </svg>
    @endif
    <div data-footer-columns class="mx-auto grid max-w-7xl grid-cols-2 gap-x-5 gap-y-10 px-4 py-12 sm:gap-x-8 sm:px-6 md:grid-cols-4 lg:gap-x-10 lg:px-8">
        @if($customFooter = \App\Support\FooterColumns::approved())
            @foreach($customFooter as $columnIndex=>$column)
                <div data-footer-editable-column="{{ $columnIndex+1 }}">
                    @if($columnIndex===0)
                        <h2 class="mb-5 text-base font-bold text-white"><x-brand-logo surface="adaptive" height="h-8" imageClass="max-w-[195px]" /></h2>
                    @endif
                    @if($column['title']!=='')<h2 class="mb-5 text-base font-bold text-white">{{ $column['title'] }}</h2>@endif
                    @if($column['description']!=='')<p class="mb-5 text-sm leading-relaxed text-slate-300">{{ $column['description'] }}</p>@endif
                    <ul class="space-y-3 text-sm text-slate-400">
                        @foreach($column['links'] as $link)
                            <li><a class="hover:text-white focus-visible:rounded-sm" href="{{ $link['url'] }}">{{ $link['label'] }}</a>@if($link['label2']!=='') <span aria-hidden="true">&amp;</span> <a class="hover:text-white focus-visible:rounded-sm" href="{{ $link['url2'] }}">{{ $link['label2'] }}</a>@endif</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        @else
        <div><h2 class="mb-5 text-base font-bold text-white"><x-brand-logo surface="adaptive" height="h-8" imageClass="max-w-[195px]" /></h2>
            @if($tagline = \App\Support\PlatformBranding::text('tagline'))
                <p class="mb-5 text-sm leading-relaxed text-slate-300">{{ $tagline }}</p>
            @endif
            <ul class="space-y-3 text-sm text-slate-400">
            <li><a class="hover:text-white" href="{{ route('information.show','about') }}">About Us <span lang="km"> (អំពីយើង)</span></a></li>
            <li><a class="hover:text-white" href="{{ route('information.show','instructors') }}">Our Instructors</a></li>
            <li><a class="hover:text-white" href="{{ route('articles.index') }}">{{ __('frontend.articles') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('information.show','careers') }}">Careers / Teach With Us</a></li>
            <li><a class="hover:text-white" href="{{ route('information.show','partners') }}">Partners &amp; Schools</a></li>
        </ul></div>
        <div><h2 class="mb-5 text-base font-bold text-white">English Courses</h2><ul class="space-y-3 text-sm text-slate-400">
            <li><a class="hover:text-white" href="{{ route('cefr.index') }}#A1">Beginner (A1–A2)</a></li>
            <li><a class="hover:text-white" href="{{ route('cefr.index') }}#B1">Intermediate (B1–B2)</a></li>
            <li><a class="hover:text-white" href="{{ route('cefr.index') }}#C1">Advanced (C1–C2)</a></li>
            <li><a class="hover:text-white" href="{{ route('categories.index',['q'=>'Business English']) }}">Business English</a></li>
            <li><a class="hover:text-white" href="{{ route('categories.index',['q'=>'EAP']) }}">Academic English (EAP)</a></li>
        </ul></div>
        <div><h2 class="mb-5 text-base font-bold text-white">Exams &amp; Teaching</h2><ul class="space-y-3 text-sm text-slate-400">
            <li><a class="hover:text-white" href="{{ route('categories.index',['q'=>'IELTS']) }}">IELTS Preparation</a></li>
            <li><a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['q'=>'TOEFL']) }}">TOEFL</a> <span aria-hidden="true">&amp;</span> <a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['q'=>'TOEIC']) }}">TOEIC</a></li>
            <li><a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['q'=>'PTE']) }}">PTE</a> <span aria-hidden="true">&amp;</span> <a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['q'=>'DET']) }}">Duolingo (DET)</a></li>
            <li><a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['q'=>'TEFL']) }}">TEFL</a> <span aria-hidden="true">&amp;</span> <a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['q'=>'TESOL']) }}">TESOL</a></li>
            <li><a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['q'=>'CELTA']) }}">CELTA</a> <span aria-hidden="true">&amp;</span> <a class="hover:text-white hover:underline focus-visible:rounded-sm" href="{{ route('categories.index',['q'=>'TKT']) }}">TKT</a></li>
        </ul></div>
        <div><h2 class="mb-5 text-base font-bold text-white">Student Support</h2><ul class="space-y-3 text-sm text-slate-400">
            <li><a class="hover:text-white" href="{{ route('information.show','placement') }}">Placement Test Information</a></li>
            <li><a class="hover:text-white" href="{{ route('information.show','scores') }}">Exam Score Guide</a></li>
            <li><a class="hover:text-white" href="{{ route('information.show','faq') }}">FAQs</a></li>
            <li><a class="hover:text-white" href="{{ route('information.show','contact') }}">Contact Us</a></li>
            <li><a class="hover:text-white" href="{{ route('certificates.verify', ['lang' => app()->getLocale()]) }}">{{ __('certificate_verification.title') }}</a></li>
            <li><a class="hover:text-white" href="{{ route('policies.index') }}">Policy Center</a></li>
            <li><a class="hover:text-white" href="{{ route('information.show','privacy') }}">Privacy</a> <span aria-hidden="true">&amp;</span> <a class="hover:text-white" href="{{ route('information.show','terms') }}">Terms</a></li>
        </ul></div>
        @endif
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
