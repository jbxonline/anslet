@use('Anslet\Http\Middleware\EnsureAdmin')
@use('Anslet\Models\KnowledgeBaseSettings')
@extends('anslet::layout')

@section('title', $article?->title ?? $section->name)

@section('styles')
    @include('anslet::documentation.contents')
    @include('anslet::documentation.styles')
@endsection

@section('sidebar')
    @include('anslet::documentation.menu')
@endsection

@section('content')
    <div class="docs-header">
        @include('anslet::knowledge-base.breadcrumbs')
        @if (KnowledgeBaseSettings::canWrite($section, auth()->user()))
            <nav class="article-actions" aria-label="Author tools">
                <a href="{{ route('anslet.articles.index', $section) }}">Manage articles</a>
                @if ($article && (EnsureAdmin::allowed(auth()->user()) || $article->created_by === (string) auth()->id()))
                    <a href="{{ route('anslet.articles.edit', [$section, $article]) }}">Edit article</a>
                @endif
                <a class="button" href="{{ route('anslet.articles.create', $section) }}">+ New article</a>
            </nav>
        @endif
    </div>
    @if ($article)
        @include('anslet::knowledge-base.article')
    @else
        <div class="empty">
            @include('anslet::empty')
            @if ($results?->total())
                <h1>No articles on this page</h1>
                <p><a href="{{ $results->url(1) }}">Go to the first page</a></p>
            @elseif ($results)
                <h1>No matching articles</h1>
                <p>Try another search or <a href="{{ $libraryUrl }}">browse all articles</a>.</p>
            @else
                <h1>No articles yet</h1>
            @endif
        </div>
    @endif
@endsection
