<div class="forum-toolbar">
    <nav class="forum-tabs" aria-label="Topic lists">
        <a href="{{ route('anslet.sections.show', [$section] + $search) }}" @if (! $archived && ! $following) aria-current="page" @endif><span>Active<span class="tab-label"> topics</span></span></a>
        @if ($profile)
            <a href="{{ route('anslet.sections.show', [$section, 'following' => 1] + $search) }}" @if ($following) aria-current="page" @endif>Following</a>
        @endif
        <a href="{{ route('anslet.sections.show', [$section, 'archived' => 1] + $search) }}" @if ($archived) aria-current="page" @endif>Archived</a>
        @if ($admin)
            <a href="{{ route('anslet.topics.reports', $section) }}">Reports @if ($reportCount)<span class="count">{{ $reportCount }}</span>@endif</a>
        @endif
    </nav>
    <div class="forum-search-field">
        <form role="search" class="forum-search" data-control action="{{ route('anslet.sections.show', $section) }}">
            @foreach ($filter as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <input type="search" name="query" aria-label="Search topics and messages" placeholder="Search discussions" maxlength="200" value="{{ $query }}"
                   @error('query') aria-invalid="true" aria-describedby="query-error" @enderror>
            <button aria-label="Search">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
                </svg>
            </button>
        </form>
        <x-anslet::form-error name="query" />
    </div>
</div>
@if ($query !== '')
    <p class="search-summary">Results for “{{ $query }}” <a href="{{ route('anslet.sections.show', [$section] + $filter) }}">Clear search</a></p>
@endif
