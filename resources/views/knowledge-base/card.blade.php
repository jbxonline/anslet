@use('Anslet\Support\KnowledgeBaseIcon')
<a class="panel library-card" href="{{ $url }}">
    @if ($item?->featuredImage && $item->featured_image_id !== ($overview->featured_image_id ?? null))
        <img class="card-image" src="{{ $item->featuredImage->data_uri }}" loading="lazy" alt="">
    @endif
    <div class="library-category">
        {{ KnowledgeBaseIcon::svg($item?->icon, $isFolder, $item?->icon_color) }}
        <span>{{ $item?->categoryLabel() ?? ($isFolder ? 'Section' : 'Article') }}</span>
        <svg class="card-arrow" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24"
             fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 12h14m-6-6 6 6-6 6"/>
        </svg>
    </div>
    <h2>{{ $heading }}</h2>
    @if (filled($intro))
        <p>{{ $intro }}</p>
    @endif
</a>
