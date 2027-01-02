@props(['label', 'count'])
<summary title="{{ $label }}" aria-label="{{ $label }}">
    <svg width="15" height="15" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
        <path d="m6 3 5 5-5 5"/>
    </svg>
    <span>{{ $label }}</span>
    @if ($count)
        <span class="count forum-alert" aria-label="{{ $count }} unread across {{ strtolower($label) }}">{{ $count }}</span>
    @endif
</summary>
