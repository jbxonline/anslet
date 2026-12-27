@use('Anslet\Http\Controllers\IconAssetController')
@use('Anslet\Support\FontAwesome')
@props([
    'name' => 'icon', 'colorName' => 'icon_color', 'label' => 'Icon and colour',
    'value' => null, 'color' => null, 'error' => null,
    'defaults' => ['' => ['icon' => 'file-lines']], 'dependsOn' => null,
])
@php
    $value = is_string($value) && FontAwesome::exists($value) ? $value : '';
    $color = FontAwesome::color($color);
    $error ??= $errors->first($name) ?: $errors->first($colorName);
    $id = str_replace(['.', '_'], '-', $name);
@endphp
@pushOnce('head', 'anslet-icon-picker')
    <style>
        @font-face { font-family: AnsletSolid; src: url("{{ IconAssetController::url('solid.woff2') }}") format('woff2') }
        @font-face { font-family: AnsletBrands; src: url("{{ IconAssetController::url('brands.woff2') }}") format('woff2') }
        @include('anslet::components.icon-picker-styles')
    </style>
    @include('anslet::components.icon-picker-script')
@endPushOnce

<div {{ $attributes->class('icon-picker') }} data-depends-on="{{ $dependsOn }}" hidden>
    <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-icon-input>
    <input type="hidden" name="{{ $colorName }}" value="{{ $color }}" data-color-input>
    @foreach ($defaults as $key => $default)
        <template data-default="{{ $key }}" data-color="{{ $default['color'] ?? '' }}">
            {{ FontAwesome::svg(null, $default['icon']) }}
        </template>
    @endforeach
    @if ($value !== '')
        <template data-original>{{ FontAwesome::svg($value, 'file-lines') }}</template>
    @endif

    <label for="{{ $id }}">{{ $label }}</label>
    <button type="button" class="icon-trigger" id="{{ $id }}" aria-haspopup="dialog"
            aria-describedby="{{ $id }}-selection{{ $error ? ' '.$id.'-error' : '' }}" @if ($error) aria-invalid="true" @endif>
        <span class="icon" aria-hidden="true"></span>
        <span id="{{ $id }}-selection" data-icon-label></span>
        <span>Change</span>
    </button>
    <x-anslet::form-error :name="$name" :message="$error" />
    <dialog aria-label="{{ $label }}">
        <div class="icon-toolbar">
            <span class="icon" aria-hidden="true"></span>
            <div>
                <h2>{{ $label }}</h2>
                <span class="hint" data-icon-label aria-live="polite"></span>
            </div>
            <div class="icon-colors" role="group" aria-label="Icon colour">
                @foreach (FontAwesome::COLORS as $swatch => $hex)
                    <button type="button" style="--swatch: {{ $hex }}" value="{{ $hex }}" aria-label="{{ $swatch }}" title="{{ $swatch }}"></button>
                @endforeach
                <label title="Custom colour">
                    <input type="color" aria-label="Custom colour">
                </label>
            </div>
        </div>
        <div class="icon-search">
            {{ FontAwesome::svg(null, 'magnifying-glass') }}
            <input type="search" placeholder="Search icons or keywords" aria-label="Search icons by name or keyword"
                   maxlength="80" autocomplete="off" spellcheck="false" autofocus>
        </div>
        <div class="icon-results" role="group" aria-label="Font Awesome icons"></div>
        <div class="icon-pages">
            <span role="status" class="hint"></span>
            <button type="button" data-previous aria-label="Previous icons">{{ FontAwesome::svg(null, 'chevron-left') }}</button>
            <button type="button" data-next aria-label="Next icons">{{ FontAwesome::svg(null, 'chevron-right') }}</button>
        </div>
        <div class="icon-actions">
            <button type="button" data-reset>Use defaults</button>
            <button type="button" class="button secondary" data-cancel>Cancel</button>
            <button type="button" data-apply>Apply</button>
        </div>
    </dialog>
</div>
