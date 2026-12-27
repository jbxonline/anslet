<div id="conversation">
    @include('anslet::sections.message-history', ['latestUrl' => $channelUrl])
    <div id="messages" role="log" tabindex="0" aria-label="Messages">
        @if ($messages->isNotEmpty())
            @include('anslet::chat.messages')
        @else
            <div class="empty">
                @include('anslet::icon', ['type' => $section->type])
                <h2>No messages yet</h2>
                @if ($profile)
                    <p>Send the first message in {{ $section->name }}.</p>
                @endif
            </div>
        @endif
    </div>
    <button type="button" id="new-messages" hidden>New messages ↓</button>
</div>
