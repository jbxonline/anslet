<span {{ $attributes->class('anslet-author') }}>
    @if ($avatar)
        <img src="{{ $avatar }}" alt="" width="28" height="28">
    @endif
    <span>By {{ $name }}</span>
</span>
