@use('Anslet\Models\Section')
@php
    $name = old('name', $section?->name);
    $slug = old('slug', $section?->slug);
@endphp
<label for="name">Section name</label>
<input id="name" name="name" type="text" required maxlength="100"
       placeholder="e.g. Getting started" value="{{ is_string($name) ? $name : '' }}"
       @error('name') aria-invalid="true" aria-describedby="name-error" autofocus @enderror>
@error('name')
    <p class="error" id="name-error">{{ $message }}</p>
@enderror
<label for="slug">Section slug{{ $section ? '' : ' (optional)' }}</label>
<div class="slug-input">
    <span id="slug-prefix">{{ Section::urlPrefix() }}</span>
    <input id="slug" name="slug" type="text" maxlength="255" autocapitalize="none" spellcheck="false"
           @if ($section) required @else placeholder="{{ $slugExample }}" @endif
           value="{{ is_string($slug) ? $slug : '' }}"
           aria-describedby="slug-prefix {{ $errors->has('slug') ? 'slug-error slug-hint' : 'slug-hint' }}"
           @error('slug') aria-invalid="true" @enderror>
</div>
@error('slug')
    <p class="error" id="slug-error">{{ $message }}</p>
@enderror
<p class="hint" id="slug-hint">
    @if (! $section)
        Leave blank to generate the slug from the section name.
    @elseif ($directory)
        The current source folder is <code>{{ $directory }}/</code>. Check the folder and reindex if you change the slug.
    @else
        If you change the slug, update any references to it in your application.
    @endif
</p>
