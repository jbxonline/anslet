@use('Anslet\Models\Section')
@php
    $name = old('name', $section?->name);
    $slug = old('slug', $section?->slug);
@endphp
<label for="name"><span class="section-name-label">Section name</span><span class="channel-name-label">Channel name</span></label>
<input id="name" name="name" type="text" required maxlength="100"
       data-required-message="Enter a section name." placeholder="e.g. Getting started" value="{{ is_string($name) ? $name : '' }}"
       @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
<x-anslet::form-error name="name" />
<p class="hint channel-name-label">For example, beta-feedback. Leave off the leading #.</p>
<label for="slug">Section slug{{ $section ? '' : ' (optional)' }}</label>
<div class="slug-input" data-control>
    <span id="slug-prefix">{{ Section::urlPrefix() }}</span>
    <input id="slug" name="slug" type="text" maxlength="255" autocapitalize="none" spellcheck="false"
           @required($section) placeholder="{{ $section ? '' : $slugExample }}"
           value="{{ is_string($slug) ? $slug : '' }}"
           aria-describedby="slug-prefix {{ $errors->has('slug') ? 'slug-error slug-hint' : 'slug-hint' }}"
           aria-invalid="{{ $errors->has('slug') ? 'true' : 'false' }}">
</div>
<x-anslet::form-error name="slug" />
<p class="hint" id="slug-hint">
    @if (! $section)
        Leave blank to generate the slug from the section name.
    @else
        If you change the slug, update any references to it in your application.
    @endif
</p>
<x-anslet::icon-picker class="section-appearance" depends-on="type"
                       :defaults="collect($types)->mapWithKeys(fn ($type) => [$type->value => $type->appearance()])->all()"
                       :value="old('icon', $section?->icon)" :color="old('icon_color', $section?->icon_color)" />
