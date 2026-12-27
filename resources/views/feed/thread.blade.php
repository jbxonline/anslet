@use('Anslet\Models\FeedEntry')
@use('Anslet\Support\Profile')
@php
    $page = request()->only('cursor');
@endphp
<section class="panel feed-thread" id="thread" aria-labelledby="thread-title" tabindex="-1">
    <div class="panel-head">
        <h2 id="thread-title">Thread</h2>
        <a href="{{ route('anslet.sections.show', [$section] + $page) }}#update-{{ $thread->id }}" aria-label="Close thread">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="m6 6 12 12M18 6 6 18"/>
            </svg>
        </a>
    </div>
    <div class="feed-entry">
        <time datetime="{{ $thread->created_at->toAtomString() }}">{{ $thread->created_at->format('M j, Y · H:i') }}</time>
        <div class="markdown" dir="auto">{{ $markdown->render($thread->message) }}</div>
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
            @include('anslet::chat.messages', ['messages' => $replies->getCollection()->reverse()])
        </div>
    </div>
    @if (! $feed->allow_replies)
        <p class="topic-closed">Replies are closed.</p>
    @elseif (! $profile)
        <p class="topic-closed">Sign in to reply.</p>
    @elseif (! $profile->canInteract())
        <p class="topic-closed"><a href="{{ Profile::editUrl($section) }}">Complete your profile</a> to reply.</p>
    @elseif (! $replies->onFirstPage())
        <p class="topic-closed"><a href="{{ route('anslet.feed.thread', [$section, $thread] + $page) }}#reply">Go to the latest replies</a></p>
    @else
        @php($body = old('message'))
        <form id="reply" method="post" action="{{ route('anslet.feed.reply', [$section, $thread] + $page) }}">
            @csrf
            <input type="hidden" name="context" value="{{ $context }}">
            <label for="message">Reply in thread <span class="hint">Markdown supported</span></label>
            <textarea name="message" id="message" rows="2" maxlength="{{ FeedEntry::MAX_LENGTH }}" required
                      placeholder="Write a reply…" aria-describedby="send-status">{{ is_string($body) ? $body : '' }}</textarea>
            <button type="submit">Send</button>
            <p id="send-status" class="error" role="status">{{ $errors->first('message') }}</p>
        </form>
        @include('anslet::sections.conversation-script')
    @endif
</section>
