<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($icon)
        @case('star')
            <path d="m12 2 3.1 6.4 7 1-5 5 1.2 7-6.3-3.3-6.3 3.3 1.2-7-5-5 7-1Z"/>
            @break
        @case('user')
            <circle cx="12" cy="8" r="4"/><path d="M4 21v-2c0-6 16-6 16 0v2"/>
            @break
        @case('heart')
            <path d="M12 21 4 13C-2 7 6 0 12 6c6-6 14 1 8 7Z"/>
            @break
        @case('chat')
            <path d="M5 4h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-9l-5 4v-4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z M8 9h8m-8 4h5"/>
            @break
        @case('flag')
            <path d="M5 22V4c6-5 8 5 15 0v10c-7 5-9-5-15 0"/>
            @break
        @case('book')
            <path d="M12 6c-3-2-6-2-10-2v15c4 0 7 0 10 2 3-2 6-2 10-2V4c-4 0-7 0-10 2v15"/>
            @break
        @case('bolt')
            <path d="M14 2 4 14h7l-1 8 10-12h-7Z"/>
            @break
        @default
            <path d="m12 2 8 3v6c0 6-5 9-8 11-3-2-8-5-8-11V5Z M8.5 11.5 11 14l4.5-5"/>
    @endswitch
</svg>
