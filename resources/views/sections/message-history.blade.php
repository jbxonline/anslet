@if ($page->hasPages())
    <nav class="library-pages" aria-label="Message history">
        @if ($page->nextPageUrl())
            <a href="{{ $page->nextPageUrl() }}">Older messages</a>
        @endif
        @if ($page->previousPageUrl())
            <a href="{{ $page->previousPageUrl() }}">Newer messages</a>
            <a href="{{ $latestUrl }}">Latest</a>
        @endif
    </nav>
@endif
