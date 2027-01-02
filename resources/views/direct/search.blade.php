@use('Anslet\Support\Realtime')
<div class="direct-search" data-url="{{ route('anslet.direct.contacts', $section) }}" data-section="{{ $section->id }}"
     @if (Realtime::options()) data-inbox="{{ Realtime::direct($section->id, (string) auth()->id()) }}" @endif>
    <form method="get" role="search" action="{{ route('anslet.sections.show', $section) }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
        </svg>
        <input type="search" name="query" maxlength="100" value="{{ $query }}" autocomplete="off" placeholder="Search people"
               aria-label="Search {{ $section->name }} by name or handle">
    </form>
    <div class="direct-contacts" aria-live="polite">
        @include('anslet::direct.contacts')
    </div>
</div>
@once
    @include('anslet::direct.script')
@endonce
