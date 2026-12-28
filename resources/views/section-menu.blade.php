@use('Anslet\Enums\SectionType')
@use('Anslet\Enums\SectionVisibility')
@use('Anslet\Http\Controllers\RealtimeController')
@use('Anslet\Http\Middleware\EnsureAdmin')
@use('Anslet\Http\Middleware\EnsureCanViewSection')
@use('Anslet\Models\ChatReader')
@use('Anslet\Models\ForumReader')
@use('Anslet\Models\Section')
@use('Anslet\Support\FontAwesome')
@use('Anslet\Support\Profile')
@use('Anslet\Support\Realtime')
@php
    $current = request()->route('section');
    $isAdmin = EnsureAdmin::allowed(auth()->user());
    $visible = EnsureCanViewSection::visibleSections($sections ?? null);
    [$channels, $other] = $visible->partition(fn ($item) => $item->type === SectionType::Channel);
    $forums = $other->where('type', SectionType::Forum)->modelKeys();
    $canInteract = auth()->check() && ($forums || $channels->isNotEmpty()) && ($profile ?? Profile::forUser(auth()->user()))->canInteract();
    $alerts = $canInteract && $forums ? ForumReader::alerts($forums, (string) auth()->id()) : [];
    $unread = $canInteract && $channels->isNotEmpty() ? ChatReader::alerts($channels->modelKeys(), (string) auth()->id()) : collect();
    // A hidden channel preview is intentionally absent from the sidebar.
    $connection = ($realtime ?? false) || ($canInteract && $channels->isNotEmpty()) ? Realtime::options() : null;
@endphp

<nav class="section-menu" aria-label="Sections">
    @if ($other->isNotEmpty() || $channels->isEmpty())
        <h2>Sections</h2>
        <div class="section-links">
            @forelse ($other as $item)
                <a href="{{ route('anslet.sections.show', $item) }}"
                   @hasSection('sidebar') title="{{ $item->name }}" @endif
                   @if ($item->is($current)) aria-current="{{ request()->routeIs('anslet.sections.show') ? 'page' : 'location' }}" @endif>
                    @include('anslet::icon', ['source' => $item])
                    <span class="section-label">{{ $item->name }}</span>
                    @if ($alerts[$item->id] ?? 0)
                        <span class="count forum-alert" title="Followed topics with unread messages"
                              aria-label="{{ $alerts[$item->id] }} followed topics with unread messages">{{ $alerts[$item->id] }}</span>
                    @endif
                </a>
            @empty
                <p>No sections available</p>
            @endforelse
        </div>
    @endif
    @if ($channels->isNotEmpty())
        <div class="channel-menu">
            <details id="channel-list">
                <summary title="Channels" aria-label="Channels">
                    <svg width="15" height="15" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="m6 3 5 5-5 5"/>
                    </svg>
                    <span>Channels</span>
                    @if ($unread->sum())
                        <span class="count forum-alert" aria-label="{{ $unread->sum() }} unread across channels">{{ $unread->sum() }}</span>
                    @endif
                </summary>
                <div class="channel-links">
                    @foreach ($channels as $item)
                        <a href="{{ route('anslet.sections.show', $item) }}" title="#{{ ltrim($item->name, '#') }}"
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
        <script>
            (() => {
                /** @type {HTMLDetailsElement} */
                const group = document.getElementById('channel-list');
                const mobile = matchMedia('(max-width: 760px)');
                const compact = () => mobile.matches || @json($__env->hasSection('sidebar'));
                const key = 'anslet.channels.' + @js(Section::urlPrefix());
                let expanded = true;
                try { expanded = localStorage.getItem(key) !== 'closed'; } catch {}
                // Resizing into the compact menu must not overwrite a desktop preference.
                let rendered;
                const size = () => {
                    rendered = !compact() && expanded;
                    group.open = rendered;
                };
                size();
                mobile.addEventListener('change', size);
                const remember = () => {
                    if (compact() || group.open === rendered) return;
                    rendered = group.open;
                    expanded = group.open;
                    try { localStorage.setItem(key, expanded ? 'open' : 'closed'); } catch {}
                };
                group.addEventListener('toggle', remember);
                window.addEventListener('pagehide', remember);
                document.addEventListener('click', event => {
                    if (compact() && !group.contains(event.target)) group.open = false;
                });
                group.addEventListener('keydown', event => {
                    if (event.key !== 'Escape' || !group.open) return;
                    group.open = false;
                    group.querySelector('summary').focus();
                });
            })();
        </script>
    @endif
    @if ($isAdmin)
        <hr>
        <a href="{{ route('anslet.dashboard') }}" title="Dashboard"
           @if (request()->routeIs('anslet.dashboard')) aria-current="page" @endif>
            <span class="icon">{{ FontAwesome::svg(null, 'table-cells-large') }}</span>
            <span class="section-label">Dashboard</span>
        </a>
    @endif
    @if ($connection)
        <script defer src="{{ route('anslet.realtime.script', ['v' => filemtime(RealtimeController::ASSET)]) }}"
                data-connection="{{ json_encode($connection) }}"
                data-auth="{{ route('anslet.realtime.auth') }}" data-csrf="{{ csrf_token() }}"
                data-unread="{{ route('anslet.realtime.unread') }}"></script>
    @endif
</nav>
