@if ($chat = $post->chatMessage)
    <div class="forum-message" @unless ($inThread ?? false) id="message-{{ $chat->id }}" @endunless>
        @include('anslet::channel.member', ['entry' => $chat, 'markdown' => $chatMarkdown])
    </div>
@else
    <header class="system-heading">
        <strong>System update</strong>
        <time datetime="{{ $post->created_at->toAtomString() }}">{{ $post->created_at->format('M j, Y · H:i') }}</time>
    </header>
    <div class="markdown" dir="auto">{{ $markdown->render($post->message) }}</div>
@endif
