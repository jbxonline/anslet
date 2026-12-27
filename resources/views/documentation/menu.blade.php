<details class="docs-menu" open>
    <summary>Contents</summary>
    <nav aria-label="{{ $section->name }} contents">
        <form role="search" action="{{ $libraryUrl }}">
            <input type="search" name="query" maxlength="200" value="{{ $query }}"
                   aria-label="Search {{ $section->name }}" placeholder="Search {{ $section->name }}"
                   @error('query') aria-invalid="true" aria-describedby="query-error" @enderror>
            <button type="submit" aria-label="Search">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
                </svg>
            </button>
            <x-anslet::form-error name="query" />
        </form>
        <div class="docs-tree">
            @if ($results)
                <div class="docs-results">
                    <h2>Search results</h2>
                    <a href="{{ $libraryUrl }}">Clear</a>
                </div>
                @foreach ($results as $page)
                    <a href="{{ $page->url($libraryUrl) }}" @if ($page->is($article)) aria-current="page" @endif>
                        {{ $page->title }}
                        @if ($page->folderPath() !== '')
                            <small>{{ $page->folderPath() }}</small>
                        @endif
                    </a>
                @endforeach
                @if ($results->hasPages())
                    <div class="library-pages">
                        @if ($results->previousPageUrl())
                            <a href="{{ $results->previousPageUrl() }}">Previous</a>
                        @endif
                        <span>Page {{ $results->currentPage() }} of {{ $results->lastPage() }}</span>
                        @if ($results->nextPageUrl())
                            <a href="{{ $results->nextPageUrl() }}">Next</a>
                        @endif
                    </div>
                @endif
            @else
                <h2>{{ $section->name }}</h2>
                @include('anslet::documentation.tree')
            @endif
        </div>
    </nav>
</details>
<script>
    (() => {
        const menu = document.querySelector('.docs-menu');
        const mobile = matchMedia('(max-width: 760px)');
        const resize = () => {
            menu.open = !mobile.matches || !!menu.querySelector('.docs-results, .error');
        };
        resize();
        mobile.addEventListener('change', resize);

        menu.addEventListener('keydown', event => {
            if (event.key === 'Escape' && mobile.matches && menu.open) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });

        const base = menu.querySelector('form').action;
        const from = document.referrer.split('?')[0];
        if (from !== base && !from.startsWith(base + '/')) {
            document.documentElement.classList.add('enter-docs');
        }

        const active = menu.querySelector('[aria-current]');
        menu.addEventListener('toggle', () => {
            if (menu.open) active?.scrollIntoView({ block: 'nearest' });
        });
    })();
</script>
