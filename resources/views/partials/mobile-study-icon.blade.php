<svg class="public-mobile-nav-icon" data-study-icon="{{ $icon }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65"
    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($icon)
        @case('courses')
            <path d="m2.5 8.2 9.5-4.7 9.5 4.7-9.5 4.7-9.5-4.7Z"/>
            <path d="M6.3 10.2v6.1c3.2 2.6 8.2 2.6 11.4 0v-6.1"/>
            <path d="M21.5 8.2v6.9m-1.2 2.1 1.2-2.1 1.2 2.1"/>
            @break
        @case('exams')
            <path d="M13.5 2.8H6a2 2 0 0 0-2 2v14.4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9.3Z"/>
            <path d="M13.5 2.8v6.5H20M7.7 11h4.8M7.7 15h2.7"/>
            <path class="public-mobile-nav-icon-motion public-mobile-nav-exam-check" pathLength="1" d="m12 16.2 2.2 2.2 4-4.5"/>
            @break
        @case('quizzes')
            <rect x="3.3" y="3.3" width="17.4" height="17.4" rx="4.7"/>
            <g class="public-mobile-nav-icon-motion public-mobile-nav-question">
                <path d="M9.2 8.9a2.9 2.9 0 1 1 4.3 2.5c-1.2.7-1.5 1.1-1.5 2.2"/>
                <circle cx="12" cy="16.6" r=".8" fill="currentColor" stroke="none"/>
            </g>
            @break
        @case('dictionary')
            <path d="M5 20V5.5A2.5 2.5 0 0 1 7.5 3M5 20a2 2 0 0 1 2-2h13v4H7a2 2 0 0 1-2-2"/>
            <g class="public-mobile-nav-icon-motion public-mobile-nav-dictionary-cover">
                <path d="M7.5 3H20v15M9.1 14l3.5-7 3.5 7m-5.7-2.4h4.4"/>
            </g>
            @break
        @case('library')
            <g class="public-mobile-nav-icon-motion public-mobile-nav-book">
                <rect x="3" y="3.7" width="5" height="16.6" rx="1.2"/>
                <path d="M3 8h5"/>
            </g>
            <g class="public-mobile-nav-icon-motion public-mobile-nav-book">
                <rect x="9.2" y="3.7" width="4.8" height="16.6" rx="1.2"/>
                <path d="M9.2 16h4.8"/>
            </g>
            <g class="public-mobile-nav-icon-motion public-mobile-nav-book">
                <rect x="16.5" y="4.6" width="4.6" height="15.8" rx="1.2" transform="rotate(-9 18.8 12.5)"/>
                <path d="m16.1 9.1 4.5-.7"/>
            </g>
            @break
    @endswitch
</svg>
