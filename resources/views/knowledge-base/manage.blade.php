@extends('anslet::layout')

@section('title', 'Manage articles')

@section('content')
    <div class="article-manager">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('anslet.sections.show', $section) }}">{{ $section->name }}</a>
        </nav>
        <div class="title section-title">
            <h1>{{ $admin ? 'All articles' : 'My articles' }}</h1>
            <a class="button" href="{{ route('anslet.articles.create', $section) }}">+ New article</a>
        </div>
        @if (session('anslet.article'))
            <p class="notice" role="status">{{ session('anslet.article') }}</p>
        @endif
        <section class="panel" aria-label="Articles">
            @forelse ($articles as $article)
                <div class="article-row">
                    <div>
                        <a href="{{ route('anslet.articles.edit', [$section, $article]) }}">{{ $article->title }}</a>
                        <p class="hint">{{ $article->folderPath() ?: $section->name }} · {{ $article->slug === null ? 'Overview' : 'Article' }}</p>
                    </div>
                    <span class="status {{ $article->published ? 'published' : '' }}">{{ $article->published ? 'Published' : 'Draft' }}</span>
                    @if ($article->published)
                        <a href="{{ $article->url(route('anslet.sections.show', $section)) }}">View</a>
                    @endif
                </div>
            @empty
                <div class="empty">
                    <h2>No articles yet</h2>
                    <p>Start a draft to write your first article.</p>
                </div>
            @endforelse
            @if ($articles->hasPages())
                <nav class="library-pages" aria-label="Article pages">
                    @if ($articles->previousPageUrl())
                        <a href="{{ $articles->previousPageUrl() }}">Previous</a>
                    @endif
                    @if ($articles->nextPageUrl())
                        <a href="{{ $articles->nextPageUrl() }}">Next</a>
                    @endif
                </nav>
            @endif
        </section>
    </div>
@endsection
