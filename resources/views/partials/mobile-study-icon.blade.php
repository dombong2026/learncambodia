<svg class="public-mobile-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($icon)
        @case('courses')
            <path d="m2 8.5 10-5 10 5-10 5-10-5Z"/>
            <path d="M6 10.5v6.2c3.5 2.9 8.5 2.9 12 0v-6.2"/>
            <path class="public-mobile-nav-icon-accent" pathLength="1" d="M22 8.5v7m-1.4 2.1L22 15.5l1 2.1"/>
            @break
        @case('exams')
            <path d="M8 4H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2"/>
            <rect x="8" y="2" width="8" height="4" rx="1.5"/>
            <path class="public-mobile-nav-icon-accent" pathLength="1" d="M8 10h8M8 14h8m-8 4h5"/>
            @break
        @case('quizzes')
            <rect x="4" y="3" width="16" height="18" rx="3"/>
            <path class="public-mobile-nav-icon-accent" pathLength="1" d="m7.5 9 1.6 1.6 3-3.3m-4.6 8 1.6 1.6 3-3.3"/>
            <path d="M14.5 9h2M14.5 15.3h2"/>
            @break
        @case('dictionary')
            <path d="M6.5 3H20v15H7a2.5 2.5 0 1 0 0 5h13M6.5 3A2.5 2.5 0 0 0 4 5.5v15"/>
            <path class="public-mobile-nav-icon-accent" pathLength="1" d="m9 14 3.5-7 3.5 7m-5.7-2.5h4.4"/>
            @break
        @case('library')
            <rect x="3" y="3" width="5" height="18" rx="1"/>
            <rect x="9" y="3" width="5" height="18" rx="1"/>
            <path d="m16 4 3.8-.8L23 20l-4.2.8L16 4Z"/>
            <path class="public-mobile-nav-icon-accent" pathLength="1" d="M3 7h5m1 0h5M3 17h5m1 0h5m3.3-10 4-.8"/>
            @break
    @endswitch
</svg>
