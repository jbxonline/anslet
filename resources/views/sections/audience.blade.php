@use('Illuminate\Support\Facades\Gate')
@php
    $visibility = old('visibility', $section ? $section->visibility?->value : 'hidden');
    $selectedRoles = session()->hasOldInput('visibility') ? (array) old('roles', []) : ($section?->roles ?? []);
@endphp
<fieldset class="audience-settings section-audience">
    <legend>Access</legend>
    @include('anslet::sections.visibility')
    <div id="visibility-help" aria-live="polite">
        <p class="hint audience-public">Anyone can read and search, including past conversations. Sign-in is required to participate.</p>
        <p class="hint audience-registered">Anyone signed in can read this section and its history.</p>
        <p class="hint audience-hidden">Only admins can open this section from the dashboard. It stays out of navigation and Support Home.</p>
        <p class="hint audience-legacy">Choose an audience to replace the previous access rules.</p>
        <p class="hint audience-private">Admins and anyone with at least one selected role can read this section and its history.</p>
        <p class="hint direct-message-settings">Members with access can find and message one another. Only the two participants can read a conversation.</p>
        @if (Gate::has('anslet.read-section') || Gate::has('anslet.view-section'))
            <p class="hint">Your application’s access rules also apply.</p>
        @endif
    </div>
    @php($roleError = $errors->first('roles') ?: $errors->first('roles.*'))
    <fieldset class="audience-roles audience-private" data-field-group
              @if ($roleError) aria-invalid="true" aria-describedby="roles-error" @endif>
        <legend>Allowed roles</legend>
        @include('anslet::sections.role-options', [
            'field' => 'roles[]', 'selected' => $selectedRoles, 'emptyMessage' => 'Only admins will have access.',
        ])
    </fieldset>
    <x-anslet::form-error name="roles" :message="$roleError" />
</fieldset>
