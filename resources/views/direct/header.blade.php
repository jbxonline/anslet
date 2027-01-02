<header class="panel-head">
    @include('anslet::avatar', ['name' => $contact->label(), 'avatar' => $contact->avatar])
    <div class="channel-title">
        <h1 id="direct-title">{{ $contact->label() }}</h1>
        <p class="hint">@if ($contact->handle) {{ '@'.$contact->handle }} · @endif Only visible to you two</p>
    </div>
    @unless ($thread)
        <a class="updates-filter unread-thread" href="{{ route('anslet.direct.show', [$section, $member, 'thread' => $unreadThread]) }}"
           @if (! $unreadThread) hidden @endif>Unread replies</a>
    @endunless
</header>
