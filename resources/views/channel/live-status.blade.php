@use('Anslet\Support\Realtime')
@php($presence = ! ($directMessage ?? false) && config('anslet.realtime.presence'))
@if ($typing || $presence)
    <div class="live-status" hidden>
        @if ($typing)
            <span class="typing" role="status" data-member="{{ json_encode(Realtime::member(auth()->user(), $profile, $section->id)) }}"
                  @if ($directMessage ?? false) data-peer="{{ $contact->label() }}" @endif hidden>
                <span></span><i aria-hidden="true"></i><i aria-hidden="true"></i><i aria-hidden="true"></i>
            </span>
        @endif
        @if ($presence)
            <details class="presence" hidden>
                <summary></summary>
                <ul aria-label="Online in this channel"></ul>
            </details>
        @endif
    </div>
@endif
