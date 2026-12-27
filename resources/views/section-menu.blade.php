@use('Anslet\Enums\SectionType')
@use('Anslet\Http\Middleware\EnsureCanViewSection')
@use('Anslet\Models\ChatReader')
@use('Anslet\Models\ForumReader')
@use('Anslet\Support\Profile')
@php
    $current = request()->route('section');
    $visible = EnsureCanViewSection::visibleSections($sections ?? null);
    $forums = $visible->where('type', SectionType::Forum)->modelKeys();
    $channels = $visible->where('type', SectionType::Chat)->modelKeys();
    $canInteract = auth()->check() && ($forums || $channels) && ($profile ?? Profile::forUser(auth()->user()))->canInteract();
    $alerts = $canInteract && $forums ? ForumReader::alerts($forums, (string) auth()->id()) : [];
    $unread = $canInteract && $channels ? ChatReader::alerts($channels, (string) auth()->id()) : [];
@endphp

<nav class="section-menu" aria-label="Sections">
    <h2>Sections</h2>
    @forelse ($visible as $item)
        <a href="{{ route('anslet.sections.show', $item) }}"
           @hasSection('sidebar') title="{{ $item->name }}" @endif
           @if ($item->is($current)) aria-current="{{ request()->routeIs('anslet.sections.show') ? 'page' : 'location' }}" @endif>
            @include('anslet::icon', [
                'type' => $item->type,
                'chatVisibility' => $item->type === SectionType::Chat ? $item->visibility?->value : null,
            ])
            <span class="section-label">{{ $item->name }}</span>
            @if ($alerts[$item->id] ?? 0)
                <span class="count forum-alert" title="Followed topics with unread messages"
                      aria-label="{{ $alerts[$item->id] }} followed topics with unread messages">{{ $alerts[$item->id] }}</span>
            @elseif ($unread[$item->id] ?? 0)
                <span class="count forum-alert" title="Unread messages"
                      aria-label="{{ $unread[$item->id] }} unread {{ $unread[$item->id] === 1 ? 'message' : 'messages' }}">{{ $unread[$item->id] }}</span>
            @endif
        </a>
    @empty
        <p>No sections available</p>
    @endforelse
</nav>
