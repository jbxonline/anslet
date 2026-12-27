@extends('anslet::layout')

@section('title', $article->title)

@section('content')
    <nav class="breadcrumbs" aria-label="Breadcrumb">
        <a href="{{ route('anslet.dashboard') }}">Dashboard</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('anslet.knowledge-base.index', $section) }}">{{ $section->name }}</a>
    </nav>
    <article class="panel library-article">
        <p class="article-path">{{ $article->path }}</p>
        <h1>{{ $article->title }}</h1>
        <div class="markdown">{{ $article->formattedContent() }}</div>
    </article>
@endsection
