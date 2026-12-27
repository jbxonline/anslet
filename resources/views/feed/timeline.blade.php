@use('Anslet\Http\Middleware\EnsureAdmin')
@use('Anslet\Support\FeedReactions')
@php
    $page = request()->only('cursor');
    $canReact = auth()->check() && $feed?->allow_reactions;
@endphp
@forelse ($entries as $update)
    @php
        $showThread = $update->replies_count || (auth()->check() && $feed->allow_replies);
    @endphp
    <article class="feed-entry" id="update-{{ $update->id }}" data-update="{{ $update->id }}"
             @if ($update->is($thread ?? null)) aria-current="true" @endif>
        <time datetime="{{ $update->created_at->toAtomString() }}">{{ $update->created_at->format('M j, Y · H:i') }}</time>
        <div class="markdown" dir="auto">{{ $markdown->render($update->message) }}</div>
        @if ($canReact || isset($reactions[$update->id]) || $showThread)
            <div class="feed-actions">
                @if ($canReact)
                    <form class="reactions" method="post" action="{{ route('anslet.feed.react', [$section, $update] + $page) }}" aria-label="Reactions">
                        @csrf
                        @foreach (FeedReactions::OPTIONS as $label => $emoji)
                            @php($reaction = $reactions[$update->id][$label] ?? null)
                            <button type="submit" name="reaction" value="{{ $label }}" title="{{ $label }}" aria-pressed="{{ $reaction?->mine ? 'true' : 'false' }}">
                                <span role="img" aria-label="{{ $label }}">{{ $emoji }}</span>
                                <span>{{ $reaction?->total }}</span>
                            </button>
                        @endforeach
                    </form>
                @elseif (isset($reactions[$update->id]))
                    <div class="reactions">
                        @foreach ($reactions[$update->id] as $label => $reaction)
                            <span><span role="img" aria-label="{{ $label }}">{{ FeedReactions::OPTIONS[$label] }}</span> {{ $reaction->total }}</span>
                        @endforeach
                    </div>
                @endif
                @if ($update->is($thread ?? null))
                    <a href="{{ route('anslet.sections.show', [$section] + $page) }}#update-{{ $update->id }}">Hide thread</a>
                @elseif ($showThread)
                    <a href="{{ route('anslet.feed.thread', [$section, $update] + $page) }}#thread">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                            <path d="M6 4h12a3 3 0 0 1 3 3v7a3 3 0 0 1-3 3h-7l-6 4v-4a3 3 0 0 1-2-3V7a3 3 0 0 1 3-3Z"/>
                        </svg>
                        {{ match ($update->replies_count) {
                            0 => 'Reply in thread',
                            1 => '1 reply',
                            default => $update->replies_count.' replies',
                        } }}
                    </a>
                @endif
            </div>
        @endif
    </article>
@empty
    <div class="empty">
        @include('anslet::empty')
        <h2>No updates yet</h2>
        @if (EnsureAdmin::allowed(auth()->user()))
            @if ($feed)
                <p>Send the first update from your app.</p>
                <code>Anslet::alert('{{ $feed->channel }}', 'Hello!');</code>
            @else
                <p><a href="{{ route('anslet.sections.edit', $section) }}">Set a channel name</a> to start receiving alerts.</p>
            @endif
        @endif
    </div>
@endforelse
@if ($entries->hasPages())
    <nav class="library-pages" aria-label="Update history">
        @if ($entries->previousPageUrl())
            <a href="{{ $entries->previousPageUrl() }}">Newer updates</a>
        @endif
        @if ($entries->nextPageUrl())
            <a href="{{ $entries->nextPageUrl() }}">Older updates</a>
        @endif
    </nav>
@endif
