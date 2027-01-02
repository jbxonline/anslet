@foreach ($messages as $entry)
    <article class="channel-post member-post" id="message-{{ $entry->id }}" data-message="{{ $entry->id }}"
             @if ($entry->is($thread ?? null)) aria-current="true" @endif>
        <div class="forum-message">
            @include('anslet::channel.member')
        </div>
        <div class="feed-actions">
            <form class="reactions" method="post" action="{{ route('anslet.direct.react', [$section, $member, $entry]) }}" aria-label="Reactions">
                @csrf
                <input type="hidden" name="context" value="{{ $context }}">
                <div class="direct-chips">
                    @foreach ($reactions[$entry->id] ?? [] as $emoji => $reaction)
                        <button type="submit" name="reaction" value="{{ $emoji }}" aria-pressed="{{ $reaction['mine'] ? 'true' : 'false' }}"
                                @disabled(! $settings->allow_reactions)>{{ $emoji }} {{ $reaction['total'] }}</button>
                    @endforeach
                </div>
                <button type="button" class="direct-react" title="Add reaction" aria-label="Add reaction" aria-haspopup="dialog"
                        @if (! $settings->allow_reactions) hidden @endif>
                    <svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.75" stroke-linecap="round" aria-hidden="true">
                        <path d="M13 3a9 9 0 1 0 8 8M8 14q4 5 8 0M9 9v1m6-1v1m4-9v6m-3-3h6"/>
                    </svg>
                </button>
                <span class="error" role="status"></span>
            </form>
            @if ($entry->is($thread ?? null))
                <a href="{{ $closeUrl }}">Hide thread</a>
            @elseif (! $entry->parent_id)
                <a href="{{ route('anslet.direct.show', [$section, $member, 'thread' => $entry->id]) }}"
                   @if (! $settings->allow_replies && ! $entry->replies_count) hidden @endif>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                        <path d="M6 4h12a3 3 0 0 1 3 3v7a3 3 0 0 1-3 3h-7l-6 4v-4a3 3 0 0 1-2-3V7a3 3 0 0 1 3-3Z"/>
                    </svg>
                    <span class="reply-count">{{ match ((int) $entry->replies_count) {
                        0 => 'Reply in thread', 1 => '1 reply', default => $entry->replies_count.' replies',
                    } }}</span>
                    <small class="direct-unread" @if (! $entry->unread_replies) hidden @endif>{{ $entry->unread_replies }} unread</small>
                </a>
            @endif
        </div>
    </article>
@endforeach
