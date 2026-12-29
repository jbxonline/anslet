@use('Anslet\Models\Section')
@php
    $name = old('name', $section?->name);
    $slug = old('slug', $section?->slug);
    $defaultPrefix = rtrim(Section::urlPrefix(), '/');
    $prefix = old('prefix', $section?->sectionPrefix() ?? $defaultPrefix);
    $editingPrefix = array_key_exists('prefix', session()->getOldInput());
@endphp
<label for="name"><span class="section-name-label">Section name</span><span class="channel-name-label">Channel name</span></label>
<input id="name" name="name" type="text" required maxlength="100"
       data-required-message="Enter a section name." placeholder="e.g. Getting started" value="{{ is_string($name) ? $name : '' }}"
       @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
<x-anslet::form-error name="name" />
<p class="hint channel-name-label">For example, beta-feedback. Leave off the leading #.</p>
<div class="slug-label">
    <label for="slug">Section slug{{ $section ? '' : ' (optional)' }}</label>
    <button type="button" id="edit-prefix" aria-controls="prefix" aria-expanded="{{ $editingPrefix ? 'true' : 'false' }}">
        {{ $editingPrefix ? 'Use default prefix' : 'Edit section prefix' }}
    </button>
</div>
<div class="slug-input" data-control>
    <input id="prefix" name="prefix" type="text" maxlength="255" autocapitalize="none" spellcheck="false"
           aria-label="Section prefix" value="{{ is_string($prefix) ? $prefix : '' }}"
           aria-describedby="prefix-hint @error('prefix') prefix-error @enderror" @error('prefix') aria-invalid="true" @enderror
           @disabled(!$editingPrefix) @if (!$editingPrefix) hidden @endif>
    <span id="slug-prefix">{{ $editingPrefix ? '/' : $prefix.'/' }}</span>
    <input id="slug" name="slug" type="text" maxlength="255" autocapitalize="none" spellcheck="false"
           @required($section) placeholder="{{ $section ? '' : $slugExample }}"
           value="{{ is_string($slug) ? $slug : '' }}"
           aria-describedby="slug-prefix {{ $errors->has('slug') ? 'slug-error slug-hint' : 'slug-hint' }}"
           aria-invalid="{{ $errors->has('slug') ? 'true' : 'false' }}">
</div>
<x-anslet::form-error name="prefix" />
<x-anslet::form-error name="slug" />
<p class="hint" id="prefix-hint" @if (!$editingPrefix) hidden @endif>Enter a path such as /help or clear the prefix to put this section at the site root.</p>
<p class="hint" id="slug-hint">
    @if (! $section)
        Leave blank to generate the slug from the section name.
    @else
        If you change the prefix or slug, update any links to this section in your application.
    @endif
</p>
<script>
    (() => {
        const button = document.getElementById('edit-prefix');
        /** @type {HTMLInputElement} */
        const input = document.getElementById('prefix');
        const prefix = document.getElementById('slug-prefix');
        /** @type {HTMLElement} */
        const hint = document.getElementById('prefix-hint');
        button.addEventListener('click', () => {
            const edit = input.hidden;
            input.disabled = false;
            input.hidden = hint.hidden = !edit;
            button.setAttribute('aria-expanded', String(edit));
            button.textContent = edit ? 'Use default prefix' : 'Edit section prefix';
            if (edit) {
                prefix.textContent = '/';
                input.select();
            } else {
                input.value = @js($defaultPrefix);
                prefix.textContent = input.value + '/';
                window.AnsletForms.setError(input, '');
            }
        });
    })();
</script>
<x-anslet::icon-picker class="section-appearance" depends-on="type"
                       :defaults="collect($types)->mapWithKeys(fn ($type) => [$type->value => $type->appearance()])->all()"
                       :value="old('icon', $section?->icon)" :color="old('icon_color', $section?->icon_color)" />
