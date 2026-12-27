@if ($results->hasPages())
    <nav class="library-pages" aria-label="{{ $label }}">
        @if ($results->previousPageUrl())
            <a href="{{ $results->previousPageUrl() }}">Previous</a>
        @endif
        <span>Page {{ $results->currentPage() }}</span>
        @if ($results->nextPageUrl())
            <a href="{{ $results->nextPageUrl() }}">Next</a>
        @endif
    </nav>
@endif
