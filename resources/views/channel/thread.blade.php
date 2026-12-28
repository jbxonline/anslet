@use('Anslet\Models\FeedEntry')
@use('Anslet\Support\Profile')
@php
    $params = request()->only('cursor', 'updates');
@endphp
<section class="panel feed-thread" id="thread" aria-labelledby="thread-title" tabindex="-1">
    <div class="panel-head">
        <h2 id="thread-title">Thread</h2>
        <a href="{{ route('anslet.sections.show', [$section] + $params) }}#update-{{ $thread->id }}" aria-label="Close thread">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="m6 6 12 12M18 6 6 18"/>
            </svg>
        </a>
    </div>
    <div class="feed-entry">
        @include('anslet::channel.post-body', ['post' => $thread, 'inThread' => true])
    </div>
    @if ($replies->hasPages())
        <nav class="library-pages" aria-label="Reply history">
            @if ($replies->nextPageUrl())
                <a href="{{ $replies->nextPageUrl() }}#thread">Older replies</a>
            @endif
            @if ($replies->previousPageUrl())
                <a href="{{ $replies->previousPageUrl() }}#thread">Newer replies</a>
            @endif
        </nav>
    @endif
    <div id="conversation">
        <div id="messages" role="log" tabindex="0" aria-label="Thread replies">
            @include('anslet::channel.messages', ['authors' => $replyAuthors, 'messages' => $replies->getCollection()->reverse()])
        </div>
    </div>
    @if (! $settings->allow_replies)
        <p class="topic-closed">Replies are closed.</p>
    @elseif (! $profile)
        <p class="topic-closed">Sign in to reply.</p>
    @elseif (! $profile->canInteract())
        <p class="topic-closed"><a href="{{ Profile::editUrl($section) }}">Complete your profile</a> to reply.</p>
    @elseif (! $replies->onFirstPage())
        <p class="topic-closed"><a href="{{ route('anslet.feed.thread', [$section, $thread] + $params) }}#reply">Go to the latest replies</a></p>
    @else
        @php($body = old('message'))
        @includeWhen($realtime, 'anslet::channel.live-status')
        <form id="reply" method="post" action="{{ route('anslet.feed.reply', [$section, $thread] + $params) }}">
            @csrf
            <input type="hidden" name="context" value="{{ $context }}">
            <x-anslet::editor name="message" label="Reply in thread" :value="$body" rows="2" :maxlength="FeedEntry::MAX_LENGTH"
                              placeholder="Write a reply…" aria-describedby="send-status" />
            <button type="submit">Send</button>
            <p id="send-status" class="error" role="status"></p>
        </form>
        @include('anslet::sections.conversation-script')
    @endif
</section>
