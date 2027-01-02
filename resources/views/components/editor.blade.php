@use('Anslet\Http\Controllers\EditorAssetController')
@props(['name', 'value' => '', 'label' => null, 'toolbar' => 'floating', 'preset' => 'standard', 'sourceMode' => false, 'error' => null])
@php
    $error ??= $errors->first($name);
    if ($error) {
        $description = trim($attributes->get('aria-describedby').' '.str_replace(['.', '_'], '-', $name).'-error');
        $attributes = $attributes->except('aria-describedby')->merge(['aria-invalid' => 'true', 'aria-describedby' => $description]);
    }
@endphp

@pushOnce('head', 'anslet-editor')
    <link rel="stylesheet" href="{{ EditorAssetController::url('css') }}">
    <style>
        @include('anslet::components.editor-styles')
    </style>
    <script defer src="{{ EditorAssetController::url('js') }}"></script>
@endPushOnce

<div class="anslet-editor" data-toolbar="{{ $toolbar }}" data-preset="{{ $preset }}">
    @if ($label || $sourceMode)
        <div class="editor-heading">
            @if ($label)
                <label id="{{ $name }}-label" for="{{ $name }}">{{ $label }}</label>
            @endif
            @if ($sourceMode)
                <div class="editor-modes" role="group" aria-label="Editing mode" hidden>
                    <button type="button" data-mode="visual" aria-pressed="true">Visual</button>
                    <button type="button" data-mode="markdown" aria-pressed="false">Markdown</button>
                </div>
            @endif
        </div>
    @endif
    <div class="editor-visual" hidden></div>
    <textarea id="{{ $name }}" name="{{ $name }}" required {{ $attributes }}>
{{ is_string($value) ? $value : '' }}</textarea>
    @if ($preset !== 'compact')
        <x-anslet::form-error :name="$name" :message="$error" />
    @endif
</div>
