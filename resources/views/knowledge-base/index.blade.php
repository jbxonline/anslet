@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    @php($libraryUrl = route('anslet.knowledge-base.index', $section))
    <nav class="breadcrumbs" aria-label="Breadcrumb">
        <a href="{{ route('anslet.dashboard') }}">Dashboard</a>
        <span aria-hidden="true">/</span>
        <span>{{ $section->name }}</span>
    </nav>
    <div class="title section-title">
        <h1>Knowledge base <span class="count">{{ $articles->total() }}</span></h1>
    </div>

    <section class="panel library" aria-label="Knowledge base articles">
        <form class="panel-head" role="search" action="{{ $libraryUrl }}">
            <input type="search" name="query" maxlength="200" value="{{ $query }}"
                   aria-label="Search articles" placeholder="Search articles"
                   @error('query') aria-invalid="true" aria-describedby="query-error" @enderror>
            <button type="submit">Search</button>
            @if ($query !== '')
                <a href="{{ $libraryUrl }}">Clear</a>
            @endif
            @error('query')
                <p class="error" id="query-error">{{ $message }}</p>
            @enderror
        </form>
        @forelse ($articles as $article)
            <a class="article-link" href="{{ $libraryUrl }}/{{ $article->encodedPath() }}">
                <span class="article-path">{{ $article->path }}</span>
                <h2>{{ $article->title }}</h2>
                <p>{{ $article->excerpt($query) }}</p>
            </a>
        @empty
            <div class="empty">
                @if ($articles->total() > 0)
                    <h2>No articles on this page</h2>
                    <p><a href="{{ $articles->url(1) }}">Go to the first page</a></p>
                @elseif ($query !== '')
                    <h2>No matching articles</h2>
                    <p>Try another search or <a href="{{ $libraryUrl }}">browse all articles</a>.</p>
                @else
                    @include('anslet::empty')
                    <h2>No articles indexed yet</h2>
                    <p>Add Markdown files to the section folder and run the indexing command below.</p>
                @endif
            </div>
        @endforelse
        @if ($articles->hasPages())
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
    </section>
    <p class="hint library-source">Source folder <code>{{ $directory }}/</code><br>
        After changes, run <code>php artisan anslet:knowledge-base:index</code>.</p>
@endsection
