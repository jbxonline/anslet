@use('Anslet\Support\KnowledgeBaseIcon')
<article class="panel library-article">
    <h1>{{ $article->icon !== null || $article->icon_color ? KnowledgeBaseIcon::svg($article->icon, $article->slug === null, $article->icon_color) : '' }}{{ $article->title }}</h1>
    <x-anslet::author :author="$article->author" />
    @if ($article->featuredImage)
        <img class="article-image" src="{{ $article->featuredImage->data_uri }}" alt="">
    @endif
    <div class="markdown">{{ $article->formattedContent($libraryUrl) }}</div>
</article>
