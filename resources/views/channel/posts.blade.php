@use('Anslet\Support\FeedReactions')
@php
    $params = $timelineParams ?? request()->only('cursor', 'updates');
    $canReact = auth()->check() && $settings->allow_reactions;
@endphp
@foreach ($posts as $post)
    @php
        $showThread = $post->replies_count || (auth()->check() && $settings->allow_replies);
    @endphp
    <article class="channel-post {{ $post->chat_message_id ? 'member-post' : 'system-post' }}"
             id="update-{{ $post->id }}" data-message="{{ $post->id }}"
             @if ($post->is($thread ?? null)) aria-current="true" @endif>
        @include('anslet::channel.post-body')
        @if ($canReact || isset($reactions[$post->id]) || $showThread)
            <div class="feed-actions">
                @if ($canReact)
                    <form class="reactions" method="post" action="{{ route('anslet.feed.react', [$section, $post] + $params) }}" aria-label="Reactions">
                        @csrf
                        @foreach (FeedReactions::OPTIONS as $label => $emoji)
                            @php($reaction = $reactions[$post->id][$label] ?? null)
                            <button type="submit" name="reaction" value="{{ $label }}" title="{{ $label }}" aria-pressed="{{ $reaction?->mine ? 'true' : 'false' }}">
                                <span role="img" aria-label="{{ $label }}">{{ $emoji }}</span>
                                <span>{{ $reaction?->total }}</span>
                            </button>
                        @endforeach
                    </form>
                @elseif (isset($reactions[$post->id]))
                    <div class="reactions">
                        @foreach ($reactions[$post->id] as $label => $reaction)
                            <span><span role="img" aria-label="{{ $label }}">{{ FeedReactions::OPTIONS[$label] }}</span> {{ $reaction->total }}</span>
                        @endforeach
                    </div>
                @endif
                @if ($post->is($thread ?? null))
                    <a href="{{ route('anslet.sections.show', [$section] + $params) }}#update-{{ $post->id }}">Hide thread</a>
                @elseif ($showThread)
                    <a href="{{ route('anslet.feed.thread', [$section, $post] + $params) }}#thread">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                            <path d="M6 4h12a3 3 0 0 1 3 3v7a3 3 0 0 1-3 3h-7l-6 4v-4a3 3 0 0 1-2-3V7a3 3 0 0 1 3-3Z"/>
                        </svg>
                        <span class="reply-count">{{ match ($post->replies_count) {
                            0 => 'Reply in thread',
                            1 => '1 reply',
                            default => $post->replies_count.' replies',
                        } }}</span>
                    </a>
                @endif
            </div>
        @endif
    </article>
@endforeach
