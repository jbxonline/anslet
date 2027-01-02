@use('Anslet\Enums\SectionType')
@use('Anslet\Enums\SectionVisibility')
@use('Anslet\Http\Middleware\EnsureAdmin')
@use('Anslet\Http\Middleware\EnsureCanViewSection')
@use('Anslet\Models\ChatReader')
@use('Anslet\Models\ForumReader')
@use('Anslet\Models\Section')
@use('Anslet\Models\Ticket')
@use('Anslet\Support\FontAwesome')
@use('Anslet\Support\MemberDirectory')
@use('Anslet\Support\Profile')
@use('Anslet\Support\Realtime')
@php
    $isAdmin = EnsureAdmin::allowed(auth()->user());
    $visible = EnsureCanViewSection::navigationSections($sections ?? null);
    [$direct, $other] = $visible->partition(fn ($item) => $item->type === SectionType::DirectMessages);
    [$channels, $other] = $other->partition(fn ($item) => $item->type === SectionType::Channel);
    $forums = $other->where('type', SectionType::Forum)->modelKeys();
    if (auth()->check() && ($forums || $channels->isNotEmpty() || $direct->isNotEmpty())) {
        $profile ??= Profile::forUser(auth()->user());
    }
    $canInteract = auth()->check() && isset($profile) && $profile->canInteract();
    $alerts = $canInteract && $forums ? ForumReader::alerts($forums, (string) auth()->id()) : collect();
    $sectionUnread = $alerts->sum();
    $ticketBoxes = [];
    if (!$collapsed) {
        foreach ($other->where('type', SectionType::SupportTickets) as $ticketSection) {
            $role = EnsureCanViewSection::ticketRole($ticketSection);
            $counts = Ticket::unread($ticketSection, $role, (string) auth()->id());
            $ticketBoxes[$ticketSection->id] = [$role->boxes(), $counts];
            $sectionUnread += array_sum($counts);
        }
    }
    $unread = $canInteract && $channels->isNotEmpty() ? ChatReader::alerts($channels->modelKeys(), (string) auth()->id()) : collect();
    $connection = $canInteract && ($channels->isNotEmpty() || ($direct->isNotEmpty() && $profile->canDirectMessage())) ? Realtime::options() : null;
@endphp

<nav id="section-menu" class="section-menu" aria-label="Sections">
    @if ($other->isNotEmpty() || $visible->isEmpty())
        <details id="section-list" data-key="anslet.sections.{{ Section::urlPrefix() }}" open>
            <x-anslet::menu-summary label="Sections" :count="$sectionUnread" />
            <div class="section-links">
                @forelse ($other as $item)
                    @php
                        $isTickets = $item->type === SectionType::SupportTickets;
                    @endphp
                    <a href="{{ route('anslet.sections.show', $item) }}"
                       @if (!$desktop && !$item->show_in_navigation) class="unlisted" aria-description="Hidden from navigation" @endif
                       @if ($desktop || $collapsed) title="{{ $item->name }}" @endif
                       @if ($item->is($current)) aria-current="{{ ! $isTickets && request()->routeIs('anslet.sections.show') ? 'page' : 'location' }}" @endif>
                        @include('anslet::icon', ['source' => $item])
                        <span class="section-label">{{ $item->name }}</span>
                        @if ($alerts[$item->id] ?? 0)
                            <span class="count forum-alert" title="Followed topics with unread messages"
                                  aria-label="{{ $alerts[$item->id] }} followed topics with unread messages">{{ $alerts[$item->id] }}</span>
                        @endif
                    </a>
                    @if (isset($ticketBoxes[$item->id]))
                        @php
                            [$boxes, $counts] = $ticketBoxes[$item->id];
                        @endphp
                        <div class="ticket-boxes" role="group" aria-label="{{ $item->name }}">
                            @foreach ($boxes as $key => $label)
                                <a href="{{ route('anslet.sections.show', [$item, 'box' => $key]) }}"
                                   @if ($item->is($current) && ($box ?? null) === $key) aria-current="{{ request()->routeIs('anslet.sections.show') ? 'page' : 'location' }}" @endif>
                                    {{ FontAwesome::svg(null, ['inbox' => 'inbox', 'mine' => 'user', 'assigned' => 'users', 'closed' => 'box-archive'][$key]) }}
                                    {{ $label }}
                                    @if ($counts[$key] ?? 0)
                                        <span class="count forum-alert" aria-label="{{ $counts[$key] }} unread {{ $counts[$key] == 1 ? 'ticket' : 'tickets' }}">{{ $counts[$key] }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    @endif
                @empty
                    <p>No sections available</p>
                @endforelse
            </div>
        </details>
    @endif
    @if ($channels->isNotEmpty())
        <div class="channel-menu">
            <details id="channel-list" data-key="anslet.channels.{{ Section::urlPrefix() }}">
                <x-anslet::menu-summary label="Channels" :count="$unread->sum()" />
                <div class="channel-links">
                    @foreach ($channels as $item)
                        <a href="{{ route('anslet.sections.show', $item) }}" title="#{{ ltrim($item->name, '#') }}"
                           @if (!$desktop && !$item->show_in_navigation) class="unlisted" aria-description="Hidden from navigation" @endif
                           @if ($connection) data-channel="{{ $item->id }}" @endif
                           @if ($item->is($current)) aria-current="{{ request()->routeIs('anslet.sections.show') ? 'page' : 'location' }}" @endif>
                            @include('anslet::icon', ['source' => $item, 'chatVisibility' => $item->visibility?->value])
                            <span class="channel-label">{{ ltrim($item->name, '#') }}</span>
                            @if ($item->visibility === SectionVisibility::Private)
                                <svg width="15" height="15" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="2" role="img" aria-label="Private channel">
                                    <rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                                </svg>
                            @endif
                            @if ($unread[$item->id] ?? 0)
                                <span class="count forum-alert" title="Unread messages"
                                      aria-label="{{ $unread[$item->id] }} unread {{ $unread[$item->id] === 1 ? 'message' : 'messages' }}">{{ $unread[$item->id] }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            </details>
            @if ($isAdmin)
                <a class="add-channel" href="{{ route('anslet.dashboard', ['add' => 'channel']) }}#section-details" title="Add channel" aria-label="Add channel">+</a>
            @endif
        </div>
    @endif
    @foreach ($direct as $dm)
        @php($contacts = $profile->canDirectMessage() ? MemberDirectory::contacts($dm) : null)
        <div @class(['channel-menu', 'direct-menu', 'unlisted' => !$desktop && !$dm->show_in_navigation])>
            <details id="direct-list-{{ $dm->id }}" data-key="anslet.direct.{{ Section::urlPrefix() }}{{ $dm->id }}">
                <x-anslet::menu-summary :label="$dm->name" :count="$contacts ? $contacts['counts']->sum() : 0" />
                <div class="channel-links">
                    @if ($contacts)
                        @include('anslet::direct.search', ['section' => $dm] + $contacts)
                    @else
                        <a href="{{ Profile::editUrl($dm) }}">Complete your profile</a>
                    @endif
                </div>
            </details>
        </div>
    @endforeach
    <script>
        (() => {
            const mobile = matchMedia('(max-width: 760px)');
            const root = document.documentElement;
            const desktop = root.classList.contains('desktop');
            const compact = () => root.dataset.navigation === 'collapsed' || (!desktop && mobile.matches);

            for (const group of document.querySelectorAll('#section-menu details')) {
                const sections = group.id === 'section-list';
                const key = group.dataset.key;
                let expanded = true;
                try { expanded = localStorage.getItem(key) !== 'closed'; } catch {}
                // Compact menus show section links directly and other groups in flyouts.
                let rendered;
                const size = () => {
                    rendered = compact() ? sections : expanded;
                    group.open = rendered;
                };
                size();
                if (desktop) {
                    new MutationObserver(size).observe(root, { attributeFilter: ['data-navigation'] });
                } else {
                    mobile.addEventListener('change', size);
                }
                const remember = () => {
                    if (compact() || group.open === rendered) return;
                    rendered = group.open;
                    expanded = group.open;
                    try { localStorage.setItem(key, expanded ? 'open' : 'closed'); } catch {}
                };
                group.addEventListener('toggle', remember);
                window.addEventListener('pagehide', remember);
                if (!sections) {
                    document.addEventListener('click', event => {
                        if (compact() && !group.contains(event.target)) group.open = false;
                    });
                }
                group.addEventListener('keydown', event => {
                    if (event.defaultPrevented || event.key !== 'Escape' || !group.open || (sections && compact())) return;
                    group.open = false;
                    group.querySelector('summary').focus();
                });
            }
        })();
    </script>
    @if ($isAdmin && !$desktop)
        <hr>
        <a href="{{ route('anslet.dashboard') }}" title="Dashboard"
           @if (request()->routeIs('anslet.dashboard')) aria-current="page" @endif>
            <span class="icon">{{ FontAwesome::svg(null, 'table-cells-large') }}</span>
            <span class="section-label">Dashboard</span>
        </a>
    @endif
    @if ($connection && !($realtime ?? false))
        @include('anslet::channel.realtime')
    @endif
</nav>
