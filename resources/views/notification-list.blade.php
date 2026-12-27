@forelse ($notifications ?? [] as $notification)
    @php
        $sender = $senders->get($notification->chat_author ?? $notification->forum_author);
        $destination = $destinations->get($notification->channel_id ?? $notification->forum_id);
    @endphp
    <form method="post" action="{{ route('anslet.notifications.open', $notification) }}">
        @csrf
        <button type="submit" class="notification-item {{ $notification->read_at ? '' : 'unread' }}">
            @include('anslet::avatar', ['name' => $sender?->label() ?? 'Member', 'avatar' => $sender?->avatar])
            <span>
                <strong>{{ $sender?->label() ?? 'Member' }}</strong> mentioned you in
                <strong>{{ $notification->title ?? $destination->name }}</strong>
                <small>
                    @if (!$notification->read_at) <b>Unread</b> · @endif
                    @if ($notification->forum_id) {{ $destination->name }} · @endif
                    <time datetime="{{ $notification->created_at->toAtomString() }}">{{ $notification->created_at->format('M j, Y · H:i') }}</time>
                </small>
            </span>
        </button>
    </form>
@empty
    <p>No notifications yet</p>
@endforelse
@if ($notifications?->hasPages())
    <nav aria-label="Notification history">
        @unless ($notifications->onFirstPage())
            <button type="button" data-page="{{ $notifications->currentPage() - 1 }}">Newer</button>
        @endunless
        @if ($notifications->hasMorePages())
            <button type="button" data-page="{{ $notifications->currentPage() + 1 }}">Older</button>
        @endif
    </nav>
@endif
