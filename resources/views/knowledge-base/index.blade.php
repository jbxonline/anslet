@use('Anslet\Support\KnowledgeBaseIcon')
@use('Anslet\Support\KnowledgeBaseStorage')
@use('Anslet\Models\KnowledgeBaseSettings')
@extends('anslet::layout')

@section('title', $title)

@section('content')
    @php($libraryUrl = route('anslet.sections.show', $section))
    @include('anslet::knowledge-base.breadcrumbs')
    @if (KnowledgeBaseSettings::canWrite($section, auth()->user()))
        <nav class="article-actions" aria-label="Author tools">
            <a href="{{ route('anslet.articles.index', $section) }}">Manage articles</a>
            <a class="button" href="{{ route('anslet.articles.create', $section) }}">+ New article</a>
        </nav>
    @endif

    <div class="library knowledge-base" role="region" aria-label="Knowledge base">
        <div class="title section-title">
            @if ($query !== '')
                <h1>{{ $title }} <span class="count">{{ $articles->total() }}</span></h1>
            @else
                <h1>{{ $overview?->icon !== null || $overview?->icon_color ? KnowledgeBaseIcon::svg($overview->icon, true, $overview->icon_color) : '' }}{{ $title }}</h1>
            @endif
            <form role="search" action="{{ $libraryUrl }}">
                <div class="search-field">
                    <input type="search" name="query" maxlength="200" value="{{ $query }}"
                           aria-label="Search articles" placeholder="Search articles"
                           @error('query') aria-invalid="true" aria-describedby="query-error" @enderror>
                    <x-anslet::form-error name="query" />
                </div>
                <button type="submit">Search</button>
                @if ($query !== '')
                    <a href="{{ $libraryUrl }}">Clear</a>
                @endif
            </form>
        </div>

        @if ($query === '')
            <x-anslet::author :author="$overview?->author" />
            @if ($overview && ($overview->storage_path || filled($overview->markdown) || $overview->featuredImage))
                <div class="library-overview">
                    <div class="markdown">{{ $overview->formattedContent($libraryUrl) }}</div>
                    @if ($overview->featuredImage)
                        <img class="overview-image" src="{{ $overview->featuredImage->data_uri }}" alt="">
                    @endif
                </div>
            @endif
            @if ($folders->isNotEmpty())
                <section class="library-grid" aria-label="Sections">
                    @foreach ($folders as $folder)
                        @include('anslet::knowledge-base.card', [
                            'item' => $folder->overview,
                            'url' => $folder->url($libraryUrl),
                            'heading' => $folder->title(),
                            'isFolder' => true,
                            'intro' => $folder->overview ? KnowledgeBaseStorage::intro($folder->overview) : null,
                        ])
                    @endforeach
                </section>
            @endif
        @endif

        @if ($articles->isNotEmpty())
            <section class="library-list" aria-label="{{ $query === '' ? 'Articles' : 'Search results' }}">
                @foreach ($articles as $article)
                    @include('anslet::knowledge-base.card', [
                        'item' => $article,
                        'url' => $article->url($libraryUrl),
                        'heading' => $article->title,
                        'isFolder' => $article->slug === null,
                        'intro' => $article->excerpt($query),
                    ])
                @endforeach
            </section>
        @elseif ($query !== '')
            <div class="panel empty">
                @if ($articles->total() > 0)
                    <h2>No articles on this page</h2>
                    <p><a href="{{ $articles->url(1) }}">Go to the first page</a></p>
                @else
                    <h2>No matching articles</h2>
                    <p>Try another search or <a href="{{ $libraryUrl }}">browse all articles</a>.</p>
                @endif
            </div>
        @elseif ($folders->isEmpty() && ! $overview)
            <div class="panel empty">
                @include('anslet::empty')
                <h2>No articles yet</h2>
            </div>
        @endif

        @if ($query !== '' && $articles->hasPages())
            <nav class="library-pages" aria-label="Article pages">
                @if ($articles->previousPageUrl())
                    <a href="{{ $articles->previousPageUrl() }}">Previous</a>
                @endif
                <span>Page {{ $articles->currentPage() }} of {{ $articles->lastPage() }}</span>
                @if ($articles->nextPageUrl())
                    <a href="{{ $articles->nextPageUrl() }}">Next</a>
                @endif
            </nav>
        @endif
    </div>
@endsection
