@extends('anslet::layout')

@section('title', 'Branding')

@section('styles')
    .branding .profile-photo { margin-top: 0; padding: 0; border: 0 }
    .logo-preview {
        justify-content: center;
        height: 76px;
        border: 1px solid var(--line);
        border-radius: 12px;
        background: var(--subtle);
    }
    .logo-preview img { max-width: 64px; height: 64px }
    .logo-preview svg { width: 46px; height: 46px }
    .branding h2 { margin: 24px 0 16px; padding-top: 20px; border-top: 1px solid var(--line) }
    .brand-colours { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px }
    .brand-colours fieldset {
        margin: 0;
        padding: 16px;
        background: var(--subtle);
        color: var(--ink);
        border: 1px solid var(--line);
        border-radius: 12px;
    }
    .brand-colours legend { float: left; width: 100%; margin-bottom: 14px; font-weight: 650 }
    .brand-colours label { clear: both; display: block; margin-bottom: 6px }
    .brand-colours label:not(:first-of-type) { margin-top: 14px }
    .colour-picker {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 7px 10px;
        border: 1px solid var(--field-line);
        border-radius: 9px;
        background: var(--surface);
    }
    .colour-picker:focus-within { border-color: var(--field-focus) }
    .colour-picker input[type=color] {
        flex: none;
        width: 30px;
        height: 30px;
        padding: 0;
        background: none;
        border: 1px solid var(--line);
        border-radius: 6px;
        overflow: hidden;
        cursor: pointer;
    }
    .colour-picker:has([hidden]) input[type=color] { width: 100% }
    .colour-picker ::-webkit-color-swatch-wrapper { padding: 0 }
    .colour-picker ::-webkit-color-swatch { border: 0 }
    .colour-picker ::-moz-color-swatch { border: 0 }
    .colour-picker input[type=text] {
        margin: 0;
        padding: 0;
        min-width: 0;
        border: 0;
        font: 14px ui-monospace, monospace;
        text-transform: uppercase;
    }
    @container (max-width: 520px) {
        .brand-colours { grid-template-columns: minmax(0, 1fr) }
    }
@endsection

@section('content')
    @php
        $title = old('app_title', $branding->app_title);
    @endphp
    <div class="section-editor">
        <div class="title">
            <h1>Branding</h1>
        </div>
        <form class="panel profile-editor branding" method="post" enctype="multipart/form-data" action="{{ route('anslet.branding.update') }}">
            @csrf
            @method('PUT')
            @if (session('anslet.branding.saved'))
                <p class="notice" role="status">Branding saved.</p>
            @endif
            <div class="profile-photo">
                <div class="brand logo-preview">
                    @include('anslet::logo')
                </div>
                <div>
                    <label for="logo">Logo</label>
                    <input id="logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp"
                           aria-describedby="logo-hint @error('logo') logo-error @enderror"
                           @error('logo') aria-invalid="true" @enderror>
                    <x-anslet::form-error name="logo" />
                    <p class="hint" id="logo-hint">JPG, PNG or WebP up to 2 MB and 4096 × 4096 pixels.</p>
                    @if ($branding->logo_id)
                        <label class="section-active">
                            <input type="checkbox" name="remove_logo" value="1" @checked(old('remove_logo'))
                                   @error('remove_logo') aria-invalid="true" aria-describedby="remove-logo-error" @enderror>
                            Remove logo
                        </label>
                        <x-anslet::form-error name="remove_logo" />
                    @endif
                </div>
            </div>

            <label for="app_title">App title</label>
            <input type="text" id="app_title" name="app_title" maxlength="100" required
                   value="{{ is_string($title) ? $title : '' }}"
                   @error('app_title') aria-invalid="true" aria-describedby="app-title-error" @enderror>
            <x-anslet::form-error name="app_title" />

            <h2>Brand colours</h2>
            <div class="brand-colours">
                @foreach (['light', 'dark'] as $mode)
                    <fieldset style="color-scheme: {{ $mode }}">
                        <legend>{{ ucfirst($mode) }} mode</legend>
                        @foreach (['primary' => 'Primary buttons', 'accent' => 'Links and icons'] as $key => $label)
                            @php
                                $field = $key.'_'.$mode;
                                $id = $key.'-'.$mode;
                                $color = old($field, $branding->$field);
                                if (! is_string($color) || $errors->has($field)) {
                                    $color = $branding->$field;
                                }
                            @endphp
                            <label for="{{ $id }}">{{ $label }}</label>
                            <div class="colour-picker" data-control>
                                <input type="color" id="{{ $id }}" name="{{ $field }}" value="{{ $color }}"
                                       @error($field) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
                                <input type="text" hidden disabled required pattern="#?[0-9a-fA-F]{6}" spellcheck="false" autocomplete="off"
                                       aria-label="{{ $label }} hex code" data-format-message="Enter a six-digit hex code, such as #5746DC.">
                            </div>
                            <x-anslet::form-error :name="$field" />
                        @endforeach
                    </fieldset>
                @endforeach
            </div>

            <div class="form-actions">
                <a href="{{ route('anslet.dashboard') }}">Cancel</a>
                <button type="submit">Save changes</button>
            </div>
        </form>
    </div>
    <script>
        (() => {
            /** @type {HTMLInputElement} */
            const file = document.getElementById('logo');
            const remove = document.querySelector('[name="remove_logo"]');
            const original = document.querySelector('.logo-preview img')?.src;
            let preview;

            function refreshLogo() {
                if (preview) URL.revokeObjectURL(preview);
                const upload = file.files[0];
                preview = upload && upload.size <= 2097152 && file.accept.split(',').includes(upload.type)
                    ? URL.createObjectURL(upload) : null;
                const src = remove?.checked ? null : preview || original;
                for (const brand of document.querySelectorAll('.logo-preview, html:not(.desktop) .bar .brand')) {
                    const image = brand.querySelector('img') || new Image();
                    if (src) {
                        image.alt = '';
                        image.src = src;
                        brand.prepend(image);
                    } else {
                        image.remove();
                    }
                }
            }

            file.addEventListener('change', () => {
                if (remove) remove.checked = false;
                refreshLogo();
            });
            remove?.addEventListener('change', () => {
                file.value = '';
                refreshLogo();
            });
            refreshLogo();

            const header = document.querySelector('.bar .brand span');
            if (header) {
                /** @type {HTMLInputElement} */
                const title = document.getElementById('app_title');
                const saved = header.textContent;
                const refreshTitle = () => header.textContent = title.value.trim() || saved;
                title.addEventListener('input', refreshTitle);
                refreshTitle();
            }

            /** @type {HTMLHtmlElement} */
            const root = document.documentElement;
            for (const picker of document.querySelectorAll('.colour-picker input[type=color]')) {
                const hex = picker.nextElementSibling;
                const apply = () => root.style.setProperty('--' + picker.id, picker.value);
                hex.hidden = hex.disabled = false;
                hex.value = picker.value;
                apply();
                picker.addEventListener('input', () => {
                    hex.value = picker.value;
                    window.AnsletForms.setError(hex, '');
                    apply();
                });
                hex.addEventListener('input', () => {
                    if (!hex.validity.valid) return;
                    picker.value = '#' + hex.value.replace(/^#/, '');
                    window.AnsletForms.setError(picker, '');
                    apply();
                });
            }
        })();
    </script>
@endsection
