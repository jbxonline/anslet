@extends('anslet::layout')

@section('title', 'Settings')

@section('styles')
    .root-redirect select { text-overflow: ellipsis }
    .root-redirect .section-active input { flex: none }
@endsection

@section('content')
    @php($target = old('root_redirect_section_id', $settings->root_redirect_section_id))
    <div class="section-editor">
        <div class="title">
            <h1>Settings</h1>
        </div>
        @if ($root === null)
            <section class="panel empty">
                <h2>Root redirect</h2>
                <p>The dashboard already uses the support root. Choose a separate dashboard path to enable redirects.</p>
            </section>
        @else
            <form class="panel profile-editor root-redirect" method="post" action="{{ route('anslet.settings.update') }}">
                @csrf
                @method('PUT')
                @if (session('anslet.settings.saved'))
                    <p class="notice" role="status">Settings saved.</p>
                @endif
                <h2>Root redirect</h2>
                <input type="hidden" name="root_redirect_enabled" value="0">
                <div>
                    <label class="section-active">
                        <input type="checkbox" id="root-redirect-enabled" name="root_redirect_enabled" value="1"
                               @checked(old('root_redirect_enabled', $settings->root_redirect_enabled))
                               aria-describedby="root-redirect-hint @error('root_redirect_enabled') root-redirect-enabled-error @enderror"
                               @error('root_redirect_enabled') aria-invalid="true" @enderror>
                        <span>Redirect visitors from <code>{{ $root }}</code></span>
                    </label>
                    <x-anslet::form-error name="root_redirect_enabled" />
                    <p class="hint" id="root-redirect-hint">When off, your app handles this URL. If no route matches, visitors see a 404.</p>
                </div>

                <label for="root-redirect-section">Redirect to</label>
                <select id="root-redirect-section" name="root_redirect_section_id"
                        aria-describedby="root-redirect-section-hint @error('root_redirect_section_id') root-redirect-section-id-error @enderror"
                        @error('root_redirect_section_id') aria-invalid="true" @enderror>
                    <option value="" @selected(blank($target))>First available section</option>
                    @foreach ($sections as $section)
                        <option value="{{ $section->id }}" @selected($target == $section->id)>{{ $section->name }}@if ($duplicates->contains($section->name)) · {{ route('anslet.sections.show', $section, false) }}@endif</option>
                    @endforeach
                </select>
                <x-anslet::form-error name="root_redirect_section_id" />
                <p class="hint" id="root-redirect-section-hint">If visitors can’t open this section, they go to the first one they can access in dashboard order.</p>
                @if ($settings->root_redirect_section_id && ! $sections->contains($settings->root_redirect_section_id))
                    <p class="hint">The saved section is unavailable. Choose a replacement or save to use the first available section.</p>
                @endif
                <div class="form-actions">
                    <a href="{{ route('anslet.dashboard') }}">Cancel</a>
                    <button type="submit">Save changes</button>
                </div>
            </form>
            <script>
                (() => {
                    /** @type {HTMLInputElement} */
                    const enabled = document.getElementById('root-redirect-enabled');
                    const section = document.getElementById('root-redirect-section');
                    const sync = () => { section.disabled = !enabled.checked; };
                    enabled.addEventListener('change', sync);
                    sync();
                })();
            </script>
        @endif
    </div>
@endsection
