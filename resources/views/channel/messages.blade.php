@foreach ($messages as $entry)
    <article class="forum-message" id="reply-{{ $entry->id }}" data-message="{{ $entry->id }}">
        @include('anslet::channel.member')
    </article>
@endforeach
