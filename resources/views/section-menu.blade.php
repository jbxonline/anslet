@use('Anslet\Enums\SectionType')
@use('Anslet\Http\Middleware\EnsureCanViewSection')
@php
    $current = request()->route('section');
    $visible = EnsureCanViewSection::visibleSections($sections ?? null);
@endphp

<nav class="section-menu" aria-label="Sections">
    <h2>Sections</h2>
    @forelse ($visible as $item)
        <a href="{{ route('anslet.sections.show', $item) }}"
           @if ($item->is($current)) aria-current="{{ request()->routeIs('anslet.sections.show') ? 'page' : 'location' }}" @endif>
            @include('anslet::icon', [
                'type' => $item->type,
                'chatVisibility' => $item->type === SectionType::Chat ? $item->chatSettings?->visibility : null,
            ])
            <span class="section-label">{{ $item->name }}</span>
        </a>
    @empty
        <p>No sections available</p>
    @endforelse
</nav>
