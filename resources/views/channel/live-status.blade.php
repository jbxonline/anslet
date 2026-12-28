@use('Anslet\Support\Realtime')
@if ($typing || config('anslet.realtime.presence'))
    <div class="live-status" hidden>
        @if ($typing)
            <span class="typing" role="status" data-member="{{ json_encode(Realtime::member(auth()->user(), $profile, $section->id)) }}" hidden>
                <span></span><i aria-hidden="true"></i><i aria-hidden="true"></i><i aria-hidden="true"></i>
            </span>
        @endif
        @if (config('anslet.realtime.presence'))
            <details class="presence" hidden>
                <summary></summary>
                <ul aria-label="Online in this channel"></ul>
            </details>
        @endif
    </div>
@endif
