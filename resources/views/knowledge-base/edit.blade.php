@extends('anslet::layout')

@section('title', $article ? 'Edit article' : 'New article')

@section('content')
    @php
        $manage = route('anslet.articles.index', $section);
        $action = $article ? route('anslet.articles.update', [$section, $article]) : route('anslet.articles.store', $section);
        $submitted = $submitted ?? session()->getOldInput();
        $field = static function ($name, $default = '') use ($submitted) {
            $value = array_key_exists($name, $submitted) ? $submitted[$name] : $default;
            return is_string($value) ? $value : '';
        };
    @endphp
    <div class="article-manager">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('anslet.sections.show', $section) }}">{{ $section->name }}</a>
            <span aria-hidden="true">/</span>
            <a href="{{ $manage }}">Manage articles</a>
        </nav>
        <div class="title section-title">
            <h1>{{ $article ? 'Edit article' : 'New article' }}</h1>
            @if ($article)
                <span class="status {{ $article->published ? 'published' : '' }}">{{ $article->published ? 'Published' : 'Draft' }}</span>
            @endif
        </div>
        <form class="panel article-editor" method="post" action="{{ $action }}">
            @csrf
            @if ($article)
                @method('PUT')
            @endif
            <label for="title">Title</label>
            <input type="text" id="title" name="title" required maxlength="255" value="{{ $field('title', $article?->title) }}"
                   @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
            <x-anslet::form-error name="title" :message="$errors->first('title')" />
            @if (! $article)
                <label for="folder">Folder (optional)</label>
                <input type="text" name="folder" id="folder" maxlength="200" placeholder="account/billing" value="{{ $field('folder') }}"
                       aria-describedby="folder-help @error('folder') folder-error @enderror" @error('folder') aria-invalid="true" @enderror>
                <x-anslet::form-error name="folder" :message="$errors->first('folder')" />
                <p class="hint" id="folder-help">Use lowercase words, hyphens and forward slashes. The folder and title set the permanent URL.</p>
                @if ($admin)
                    <label class="section-active">
                        <input type="checkbox" name="overview" value="1" @checked($field('overview') === '1')
                               @error('overview') aria-invalid="true" aria-describedby="overview-error" @enderror>
                        Use this page as the folder introduction
                    </label>
                    <x-anslet::form-error name="overview" :message="$errors->first('overview')" />
                @endif
            @else
                <p class="hint">{{ $article->url(route('anslet.sections.show', $section)) }}</p>
            @endif
            <x-anslet::editor name="markdown" label="Article body" :error="$errors->first('markdown')" toolbar="fixed" preset="article" :source-mode="true"
                              data-upload-url="{{ route('anslet.articles.upload', $section) }}"
                              :value="$field('markdown', $markdown)" rows="16" maxlength="200000"
                              aria-describedby="markdown-help" />
            <p class="hint" id="image-status" role="status" hidden></p>
            <p class="hint" id="markdown-help">Use relative links such as [Change plan](change-plan.md) to link to another article in this folder.</p>
            <label for="intro">Card summary (optional)</label>
            <input type="text" id="intro" name="intro" maxlength="500" value="{{ $field('intro', $intro) }}"
                   @error('intro') aria-invalid="true" aria-describedby="intro-error" @enderror>
            <x-anslet::form-error name="intro" :message="$errors->first('intro')" />
            <div class="section-options">
                <div>
                    <label for="category">Category (optional)</label>
                    <input type="text" id="category" name="category" maxlength="100" value="{{ $field('category', $article?->category) }}"
                           @error('category') aria-invalid="true" aria-describedby="category-error" @enderror>
                    <x-anslet::form-error name="category" :message="$errors->first('category')" />
                </div>
                <div>
                    <x-anslet::icon-picker label="Icon and colour (optional)" depends-on="overview"
                                           :defaults="['' => ['icon' => $article && $article->slug === null ? 'folder' : 'file-lines'], 1 => ['icon' => 'folder']]"
                                           :value="$field('icon', $article?->icon)" :color="$field('icon_color', $article?->icon_color)"
                                           :error="$errors->first('icon') ?: $errors->first('icon_color')" />
                </div>
            </div>
            <label for="tags">Tags (comma-separated)</label>
            <input type="text" id="tags" name="tags" maxlength="500" value="{{ $field('tags', implode(', ', $article?->tags ?? [])) }}"
                   @error('tags') aria-invalid="true" aria-describedby="tags-error" @enderror>
            <x-anslet::form-error name="tags" :message="$errors->first('tags')" />
            <div class="form-actions">
                <a href="{{ $manage }}">Cancel</a>
                <button class="button secondary" name="published" value="0">{{ $article?->published ? 'Move to draft' : 'Save draft' }}</button>
                <button name="published" value="1">{{ $article?->published ? 'Update article' : 'Publish article' }}</button>
            </div>
            <x-anslet::form-error name="published" :message="$errors->first('published')" />
        </form>
        @if ($article && $admin)
            <details class="article-delete">
                <summary>Delete article</summary>
                <form method="post" action="{{ route('anslet.articles.destroy', [$section, $article]) }}">
                    @csrf
                    @method('DELETE')
                    <p>Permanently delete “{{ $article->title }}”?</p>
                    <button class="danger">Confirm deletion</button>
                </form>
            </details>
        @endif
    </div>
    <dialog id="article-image" aria-labelledby="image-heading">
        <form method="dialog">
            <h2 id="image-heading">Insert image</h2>
            <div data-source>
                <label for="image-file">Upload an image</label>
                <input type="file" id="image-file" name="image" accept="image/png,image/jpeg,image/webp" aria-describedby="upload-help" autofocus>
                <p class="hint" id="upload-help">PNG, JPEG or WebP up to 20 MB. You can also drop or paste images in the editor.</p>
                <label for="image-url">Or use an image URL</label>
                <input type="url" name="src" id="image-url" placeholder="https://…" pattern="https?://.+" required
                       data-required-message="Choose an image file or enter an image URL."
                       data-format-message="Enter a valid HTTP or HTTPS image URL.">
            </div>
            <label for="image-alt">Image description</label>
            <input type="text" name="alt" id="image-alt" aria-describedby="image-help">
            <p class="hint" id="image-help">Describe the image for screen readers. Leave blank for a decorative image.</p>
            <div class="form-actions">
                <button type="button" class="button secondary" data-cancel>Cancel</button>
                <button value="insert">Insert image</button>
            </div>
        </form>
    </dialog>
@endsection
