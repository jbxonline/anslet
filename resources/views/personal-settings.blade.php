@use('Anslet\Models\UserSettings')
@use('Anslet\Support\Profile')
@extends('anslet::layout')

@section('title', 'Personal settings')

@section('styles')
    .support-profile, .theme-picker { max-width: 860px }
    .support-profile h2 { margin-bottom: 0 }
    .profile-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(260px, 100%), 1fr)); gap: 18px; margin-top: 20px }
    .support-profile .profile-photo { border: 0; padding: 0 }
    .support-profile ~ .theme-picker { border-top: 1px solid var(--line) }
    .theme-picker fieldset { margin: 0 }
    .theme-picker .form-actions { flex-wrap: wrap; row-gap: 10px }
    .theme-picker [role=status] { margin-right: auto; color: var(--menu-selected) }
    .theme-picker button[type=reset] { padding-inline: 0; background: none; color: var(--muted); box-shadow: none }
    .theme-picker legend { font-size: 19px; font-weight: 650; letter-spacing: -.5px }
    .theme-options { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin-top: 20px }
    .theme-card {
        display: block;
        border: 1px solid var(--field-line);
        border-radius: 12px;
        overflow: hidden;
        cursor: pointer;
    }
    .theme-card:hover { border-color: var(--field-focus) }
    .theme-card:has(:checked) { border-color: var(--menu-selected); background: var(--subtle) }
    .theme-card:has(:focus-visible) { outline: 1px solid var(--field-focus); outline-offset: 3px }
    .theme-name { display: flex; align-items: center; padding: 11px 14px; gap: 4px }
    .theme-name input { accent-color: var(--menu-selected); flex: none }
    .theme-preview {
        display: grid;
        grid-template-columns: 27% 1fr;
        grid-template-rows: 23px 1fr;
        height: 114px;
        color: var(--ink);
        background: var(--navigation-surface);
        border-bottom: 1px solid var(--line);
    }
    .theme-preview::before, .theme-preview::after, .theme-sample::after {
        content: ""; height: 5px; border-radius: 5px; background: currentColor;
    }
    .theme-preview::before { grid-column: 1 / -1; width: 20%; margin: auto 10px; opacity: .6 }
    .theme-preview::after { grid-area: 2 / 1; margin: 14px 22%; box-shadow: 0 13px, 0 26px; opacity: .28 }
    .theme-sample {
        grid-area: 2 / 2; background: var(--surface); padding: 10px 12%;
        border-left: 1px solid var(--line); border-top: 1px solid var(--line);
        font: 600 24px/1.25 var(--font);
    }
    .theme-sample::after { display: block; margin-top: 8px; box-shadow: 0 12px; opacity: .2 }
    @container content (max-width: 560px) {
        .theme-picker [role=status]:not(:empty) { flex-basis: 100% }
        .theme-options { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px }
        .theme-name { padding: 10px }
        .theme-preview { height: 98px; grid-template-rows: 20px 1fr }
    }
@endsection

@section('content')
    <div class="section-editor">
        @include('anslet::settings-header')
        @includeWhen(Profile::usesAnslet(), 'anslet::profile')
        <form id="theme" class="panel profile-editor theme-picker" method="post" action="{{ route('anslet.personal.update') }}" autocomplete="off">
            @csrf
            @method('PUT')
            @if ($sectionId)
                <input type="hidden" name="section" value="{{ $sectionId }}">
            @endif
            <fieldset data-field-group aria-describedby="theme-hint @error('theme') theme-error @enderror"
                      @error('theme') aria-invalid="true" @enderror>
                <legend>Your theme</legend>
                <p class="hint" id="theme-hint">Only you see this theme. It follows your account across devices.</p>
                <div class="theme-options">
                    @foreach (UserSettings::THEMES as $choice)
                        <label class="theme-card">
                            <span class="theme-preview" data-theme="{{ $choice }}" aria-hidden="true">
                                <span class="theme-sample">Aa</span>
                            </span>
                            <span class="theme-name">
                                {{ ucfirst($choice) }}
                                <input type="radio" name="theme" value="{{ $choice }}" @checked($choice === $userTheme)>
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <x-anslet::form-error name="theme" />
            <div class="form-actions">
                <span role="status">@if (session('anslet.theme.saved'))Theme saved to your account.@endif</span>
                <button type="reset">Cancel</button>
                <button type="submit">Save theme</button>
            </div>
        </form>
    </div>
    <script>
        (() => {
            const form = document.getElementById('theme');
            if (!(form instanceof HTMLFormElement)) return;
            const status = form.querySelector('[role=status]');
            const preview = () => {
                document.documentElement.dataset.theme = form.querySelector('input[name=theme]:checked').value;
                status.textContent = '';
            };
            form.addEventListener('change', preview);
            form.addEventListener('reset', () => requestAnimationFrame(preview));

            // Keep any unsaved profile fields and photo in place.
            if (!window.fetch) return;
            form.addEventListener('submit', async event => {
                event.preventDefault();
                const body = new FormData(form);
                const controls = form.querySelectorAll('fieldset, button');
                const selected = form.querySelector('input[name=theme]:checked');
                window.AnsletForms.setError(selected, '');
                controls.forEach(control => control.disabled = true);
                status.textContent = 'Saving…';
                function failed() {
                    status.textContent = '';
                    window.AnsletForms.setError(selected, 'Could not save the theme. Please try again.');
                }
                try {
                    const response = await fetch(form.action, {method: 'POST', body, headers: {Accept: 'application/json'}});
                    if (response.status !== 204) return failed();
                    for (const radio of form.querySelectorAll('input[name=theme]')) radio.defaultChecked = radio.checked;
                    status.textContent = 'Theme saved to your account.';
                } catch {
                    failed();
                } finally {
                    controls.forEach(control => control.disabled = false);
                }
            });
        })();
    </script>
@endsection
