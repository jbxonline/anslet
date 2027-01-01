@use('Anslet\Support\FontAwesome')
@if ($chat = $post->chatMessage)
    <div class="forum-message" @unless ($inThread ?? false) id="message-{{ $chat->id }}" @endunless>
        @include('anslet::channel.member', ['entry' => $chat, 'markdown' => $chatMarkdown])
    </div>
@else
    <header class="system-heading">
        @if ($sender = $post->webhook_sender)
            {{ FontAwesome::svg($sender['icon'], 'plug', $sender['icon_color']) }}
            <strong><bdi>{{ $sender['name'] }}</bdi></strong>
            <span>Webhook</span>
        @else
            <strong>System update</strong>
        @endif
        <time datetime="{{ $post->created_at->toAtomString() }}">{{ $post->created_at->format('M j, Y · H:i') }}</time>
    </header>
    <div class="markdown" dir="auto">{{ $markdown->render($post->message) }}</div>
@endif
