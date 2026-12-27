@use('Anslet\Support\KnowledgeBaseIcon')
@extends('anslet::layout')

@section('title', $article->title)

@section('content')
    @php($libraryUrl = route('anslet.sections.show', $section))
    @include('anslet::knowledge-base.breadcrumbs')
    <article class="panel library-article">
        <h1>{{ $article->icon ? KnowledgeBaseIcon::svg($article->icon, false) : '' }}{{ $article->title }}</h1>
        <x-anslet::author :author="$article->author" />
        @if ($article->featuredImage)
            <img class="article-image" src="{{ $article->featuredImage->data_uri }}" alt="">
        @endif
        <div class="markdown">{{ $article->formattedContent($libraryUrl) }}</div>
    </article>
@endsection
