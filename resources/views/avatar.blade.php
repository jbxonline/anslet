@use('Illuminate\Support\Str')
<span class="avatar" aria-hidden="true">
    {{ Str::substr(Str::initials($name, true), 0, 2) }}
    @if ($avatar)
        <img src="{{ $avatar }}" alt="">
    @endif
</span>
