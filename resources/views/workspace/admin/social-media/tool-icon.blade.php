<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($tool)
        @case('undo')<path d="M9 14 4 9l5-5 M4 9h10a5 5 0 0 1 0 10h-3"/>@break
        @case('redo')<path d="m15 14 5-5-5-5 M20 9H10a5 5 0 0 0 0 10h3"/>@break
        @case('bold')<path d="M6 4h7a4 4 0 0 1 0 8H6z M6 12h8a4 4 0 0 1 0 8H6z"/>@break
        @case('italic')<path d="M19 4h-9 M14 4 10 20 M5 20h9"/>@break
        @case('underline')<path d="M6 4v8a6 6 0 0 0 12 0V4 M4 21h16"/>@break
        @case('strike')<path d="M4 12h16 M17 7a5 5 0 0 0-5-3c-5 0-6 5-2 7 M7 17a5 5 0 0 0 5 3c5 0 6-5 2-7"/>@break
        @case('heading')<path d="M5 4v16 M19 4v16 M5 12h14"/>@break
        @case('bullets')<path d="M8 6h13 M8 12h13 M8 18h13 M3 6h.01 M3 12h.01 M3 18h.01"/>@break
        @case('numbers')<path d="M10 6h11 M10 12h11 M10 18h11 M3 3h2v5 M3 12c4-4 6 0 0 4h4"/>@break
        @case('checklist')<path d="m3 6 2 2 4-4 M11 6h10 M3 14l2 2 4-4 M11 14h10"/>@break
        @case('quote')<path d="M4 11h6v8H3v-7c0-4 2-7 6-8 M15 11h6v8h-7v-7c0-4 2-7 6-8"/>@break
        @case('indent')<path d="M3 5h18 M3 19h18 M10 10h11 M10 14h11 M3 9l4 3-4 3"/>@break
        @case('divider')<path d="M3 12h18"/>@break
        @case('link')<path d="M10 13a4 4 0 0 0 6 0l4-4a4 4 0 0 0-6-6l-2 2 M14 11a4 4 0 0 0-6 0l-4 4a4 4 0 0 0 6 6l2-2"/>@break
        @case('hashtag')<path d="M10 3 6 21 M18 3l-4 18 M4 9h17 M3 15h17"/>@break
        @case('upper')<path d="m3 18 6-14 6 14 M5 13h8 M19 19V6 m-3 3 3-3 3 3"/>@break
        @case('lower')<path d="m3 18 6-14 6 14 M5 13h8 M19 5v13 m-3-3 3 3 3-3"/>@break
        @case('trim')<path d="M4 6h16 M7 12h10 M9 18h6"/>@break
        @case('selectall')<path d="M8 3H3v5 M16 3h5v5 M21 16v5h-5 M3 16v5h5 M8 8h8v8H8z"/>@break
        @case('copy')<path d="M8 8h13v13H8z M16 8V3H3v13h5"/>@break
        @case('clear')<path d="m4 14 10-10 6 6-10 10H8z M10 8l6 6 M10 20h11"/>@break
        @case('emoji')<path d="M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18 M8 14q4 5 8 0 M9 9h.01 M15 9h.01"/>@break
    @endswitch
</svg>
