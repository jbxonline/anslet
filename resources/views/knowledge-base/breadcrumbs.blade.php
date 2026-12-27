<nav class="breadcrumbs library-trail" aria-label="Breadcrumb">
    @if (isset($article) || $breadcrumbs->isNotEmpty() || $query !== '')
        <a href="{{ $libraryUrl }}">{{ $section->name }}</a>
    @else
        <span aria-current="page">{{ $section->name }}</span>
    @endif
    @foreach ($breadcrumbs as $folder)
        <span aria-hidden="true">/</span>
        @if ($loop->last && ! isset($article))
            <span aria-current="page">{{ $folder->title() }}</span>
        @else
            <a href="{{ $folder->url($libraryUrl) }}">{{ $folder->title() }}</a>
        @endif
    @endforeach
</nav>
