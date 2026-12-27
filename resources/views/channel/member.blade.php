@php
    $author = $authors->get($entry->user_id);
    $name = $author?->label() ?? 'Member';
@endphp
@include('anslet::avatar', ['avatar' => $author?->avatar])
<div>
    <header>
        <strong>{{ $name }}</strong>
        @if ($author?->displayName && $author->handle)
            <span>{{ '@'.$author->handle }}</span>
        @endif
        <time datetime="{{ $entry->created_at->toAtomString() }}">{{ $entry->created_at->format('M j, Y · H:i') }}</time>
    </header>
    <div class="markdown" dir="auto">{{ $markdown->render($entry->body) }}</div>
</div>
