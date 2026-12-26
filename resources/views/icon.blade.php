@use('Anslet\Enums\SectionType')
<span class="icon {{ $type->value }}" aria-hidden="true">
    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        @switch($type)
            @case(SectionType::Faq)
                <circle cx="12" cy="12" r="9"/>
                <path d="M9.3 9a2.8 2.8 0 1 1 4.1 2.6c-1 .5-1.4 1-1.4 2M12 17h.01"/>
                @break
            @case(SectionType::KnowledgeBase)
                <path d="M12 6C9 4.1 5.4 4 2.5 5v14c3-1 6.5-.9 9.5 1 3-1.9 6.5-2 9.5-1V5C18.5 4 15 4.1 12 6v14"/>
                @break
            @case(SectionType::Forum)
                <circle cx="9" cy="8" r="3.5"/>
                <path d="M2 20a7 6 0 0 1 14 0M16 5a3.5 3.5 0 0 1 0 6.5M17.5 14.3A6 6 0 0 1 22 20"/>
                @break
            @case(SectionType::Chat)
                <path d="M3 10a6 6 0 0 1 6-6h6a6 6 0 0 1 6 6v2a6 6 0 0 1-6 6h-5l-6 3 1-4.5A6 6 0 0 1 3 12Z"/>
                <path d="M8 11h.01M12 11h.01M16 11h.01"/>
                @break
            @case(SectionType::SystemFeed)
                <path d="M3 12h4l3-9 4 18 3-9h4"/>
                @break
        @endswitch
    </svg>
</span>
