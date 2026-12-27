@use('Illuminate\Support\Facades\Gate')
@php
    $visibility = $audience?->visibility ?? (($legacy ?? false) ? 'host' : 'private');
    $selectedRoles = old($key) !== null ? (array) old("$key.roles", []) : ($audience?->roles ?? []);
@endphp
<label for="{{ $key }}-visibility">Who can access this {{ $key === 'chat' ? 'channel' : $key }}?</label>
<select name="{{ $key }}[visibility]" id="{{ $key }}-visibility">
    @foreach (['private' => 'Private', 'public' => 'Public', 'host' => 'Host application'] as $value => $label)
        @if ($value !== 'host' || $visibility === 'host')
            <option value="{{ $value }}" @selected(old("$key.visibility", $visibility) === $value)>{{ $label }}</option>
        @endif
    @endforeach
</select>
<p class="hint audience-public">All signed-in users can read this {{ match ($key) {
    'forum' => 'forum and reply to open topics',
    'chat' => 'channel',
    'feed' => 'feed',
} }}.</p>
<div class="audience-private">
    <p class="hint">Admins and anyone with a selected role can enter. Leave all unchecked for admins only.</p>
    @if ($audienceRoles->isNotEmpty())
        <fieldset class="audience-roles">
            <legend>Allowed roles</legend>
            @foreach ($audienceRoles as $role)
                <label class="section-active">
                    <input type="checkbox" name="{{ $key }}[roles][]" value="{{ $role->key() }}" @checked(in_array($role->key(), $selectedRoles, true))>
                    <span>{{ $role->display_name }}@if ($role->name && $role->name !== $role->display_name) ({{ $role->name }})@endif</span>
                </label>
            @endforeach
        </fieldset>
    @else
        <p class="hint">No roles available yet.</p>
    @endif
</div>
@if (Gate::has('anslet.view-section'))
    <p class="hint">Your application’s access rules also apply.</p>
@elseif ($visibility === 'host')
    <p class="hint audience-host">Only admins have access until your application grants it.</p>
@endif
