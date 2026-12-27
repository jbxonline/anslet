@foreach ($directory->articles as $page)
    <a href="{{ $page->url($libraryUrl) }}" @if ($page->is($article)) aria-current="page" @endif>{{ $page->title }}</a>
@endforeach
@foreach ($directory->folders as $folder)
    <details @if (str_starts_with($article->path, $folder->path.'/')) open @endif>
        <summary>{{ $folder->title() }}</summary>
        <div class="docs-branch">
            @include('anslet::documentation.tree', ['directory' => $folder])
        </div>
    </details>
@endforeach
