@use('Anslet\Models\KnowledgeBaseSettings')
@use('Anslet\Http\Middleware\EnsureAdmin')
@extends('anslet::layout')

@section('title', $article->title)

@section('content')
    @php($libraryUrl = route('anslet.sections.show', $section))
    @include('anslet::knowledge-base.breadcrumbs')
    @if (KnowledgeBaseSettings::canWrite($section, auth()->user()) && (EnsureAdmin::allowed(auth()->user()) || $article->created_by === (string) auth()->id()))
        <nav class="article-actions" aria-label="Author tools">
            <a href="{{ route('anslet.articles.index', $section) }}">Manage articles</a>
            <a class="button" href="{{ route('anslet.articles.edit', [$section, $article]) }}">Edit article</a>
        </nav>
    @endif
    @include('anslet::knowledge-base.article')
@endsection
