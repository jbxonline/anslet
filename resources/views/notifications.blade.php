@use('Anslet\Support\MentionInbox')
@php
    $inbox = new MentionInbox($profile, $sections ?? null);
    $unread = $inbox->unread();
@endphp
<button type="button" class="account-trigger" id="notification-bell" popovertarget="notifications"
        aria-label="Notifications, {{ $unread }} unread" title="Notifications">
    <svg width="27" height="27" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M5 10a7 7 0 0 1 14 0c0 5 2 5 2 7H3c0-2 2-2 2-7Zm5 10a2.4 2.4 0 0 0 4 0"/>
    </svg>
    <span @if (!$unread) hidden @endif>{{ $unread > 99 ? '99+' : $unread }}</span>
</button>
<aside id="notifications" popover aria-labelledby="notification-title" data-url="{{ route('anslet.notifications.index') }}">
    <h2 id="notification-title">Notifications</h2>
    <div id="notification-list">
        @include('anslet::notification-list', $inbox->page())
    </div>
</aside>
