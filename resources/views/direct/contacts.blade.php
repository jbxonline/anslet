@forelse ($people as $id => $person)
    <a href="{{ route('anslet.direct.show', [$section, $id]) }}"
       @if ($section->is(request()->route('section')) && request()->route('member') === (string) $id) aria-current="page" @endif>
        @include('anslet::avatar', ['name' => $person->label(), 'avatar' => $person->avatar])
        <span class="channel-label">{{ $person->label() }}
            @if ($query !== '' && $person->displayName && $person->handle)
                <small>{{ '@'.$person->handle }}</small>
            @endif
        </span>
        @if ($counts[$id] ?? 0)
            <span class="count forum-alert" aria-label="{{ $counts[$id] }} unread {{ $counts[$id] == 1 ? 'message' : 'messages' }}">{{ $counts[$id] }}</span>
        @endif
    </a>
@empty
    <span class="direct-empty">{{ $query === '' ? 'No recent conversations' : 'No matching people' }}</span>
@endforelse
