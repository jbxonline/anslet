@use('Illuminate\Support\Facades\Gate')
@php
    $visibility = old('visibility', $section ? $section->visibility?->value : 'hidden');
    $selectedRoles = session()->hasOldInput('visibility') ? (array) old('roles', []) : ($section?->roles ?? []);
@endphp
<fieldset class="audience-settings">
    <legend>Access</legend>
    @if ($errors->hasAny(['visibility', 'roles', 'roles.*']))
        <p class="error" role="alert">{{ $errors->first('visibility') ?: $errors->first('roles') ?: $errors->first('roles.*') }}</p>
    @endif
    @include('anslet::sections.visibility')
    <div id="visibility-help" aria-live="polite">
        <p class="hint audience-public">Anyone can read and search, including past conversations. Sign-in is required to participate.</p>
        <p class="hint audience-registered">Anyone signed in can read this section and its history.</p>
        <p class="hint audience-hidden">Only admins can open this section from the dashboard. It stays out of navigation and Support Home.</p>
        <p class="hint audience-legacy">Choose an audience to replace the previous access rules.</p>
        <p class="hint audience-private">Admins and anyone with at least one selected role can read this section and its history.</p>
        @if (Gate::has('anslet.read-section') || Gate::has('anslet.view-section'))
            <p class="hint">Your application’s access rules also apply.</p>
        @endif
    </div>
    <fieldset class="audience-roles audience-private">
        <legend>Allowed roles</legend>
        @forelse ($audienceRoles as $role)
            <label class="section-active">
                <input type="checkbox" name="roles[]" value="{{ $role->key() }}" @checked(in_array($role->key(), $selectedRoles, true))>
                <span>{{ $role->display_name }}{{ $role->name && $role->name !== $role->display_name ? ' ('.$role->name.')' : '' }}</span>
            </label>
        @empty
            <p class="hint">No roles available yet. Only admins will have access.</p>
        @endforelse
    </fieldset>
</fieldset>
