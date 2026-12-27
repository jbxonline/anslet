@forelse ($audienceRoles as $role)
    <label class="section-active">
        <input type="checkbox" name="{{ $field }}" value="{{ $role->key() }}" @checked(in_array($role->key(), $selected, true))>
        <span>{{ $role->display_name }}{{ $role->name && $role->name !== $role->display_name ? ' ('.$role->name.')' : '' }}</span>
    </label>
@empty
    <p class="hint">No roles available yet. {{ $emptyMessage }}</p>
@endforelse
