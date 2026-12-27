@use('Anslet\Roles\Role')
@extends('anslet::layout')

@section('title', $role ? 'Edit role' : 'Add role')

@section('content')
    <div class="section-editor">
        @include('anslet::roles.breadcrumbs')
        <div class="title section-title">
            <h1>{{ $role ? 'Edit role' : 'Add role' }}</h1>
        </div>
        <form class="panel role-editor" method="post" action="{{ $role ? route('anslet.roles.update', $role->key()) : route('anslet.roles.store') }}">
            @csrf
            @if ($role)
                @method('PUT')
            @endif
            @if (config('anslet.roles.driver') === 'spatie')
                @php($name = old('name', $role?->name))
                @if ($role)
                    <input type="hidden" name="original_name" value="{{ $role->name }}">
                @endif
                <label for="name">Spatie role name</label>
                <input type="text" id="name" name="name" required maxlength="255" value="{{ is_string($name) ? $name : '' }}" aria-describedby="name-hint @error('name') name-error @enderror" @error('name') aria-invalid="true" @enderror>
                <x-anslet::form-error name="name" />
                <p class="hint" id="name-hint">The host application uses this name for access checks. Renaming a role can affect access.</p>
            @endif
            @php($displayName = old('display_name', $role?->display_name))
            <label for="display_name">Display name</label>
            <input type="text" id="display_name" name="display_name" required maxlength="255"
                   value="{{ is_string($displayName) ? $displayName : '' }}"
                   @error('display_name') aria-invalid="true" aria-describedby="display-name-error" @enderror>
            <x-anslet::form-error name="display_name" />

            @php($color = old('color', $role?->color ?? Role::DEFAULT_COLOR))
            <label for="color">Role color</label>
            <input type="color" id="color" name="color" value="{{ is_string($color) ? $color : Role::DEFAULT_COLOR }}"
                   @error('color') aria-invalid="true" aria-describedby="color-error" @enderror>
            <x-anslet::form-error name="color" />

            <fieldset>
                <legend>Icon</legend>
                <div class="role-icons" data-field-group data-required-message="Choose a role icon." role="radiogroup" aria-label="Icon"
                     @error('icon') aria-invalid="true" aria-describedby="icon-error" @enderror>
                    @foreach (Role::ICONS as $icon)
                        <label class="choice">
                            @include('anslet::roles.icon')
                            {{ ucfirst($icon) }}
                            <input type="radio" name="icon" value="{{ $icon }}" required @checked(old('icon', $role?->icon ?? Role::DEFAULT_ICON) === $icon)>
                        </label>
                    @endforeach
                </div>
                <x-anslet::form-error name="icon" />
            </fieldset>
            <div class="form-actions">
                <a href="{{ route('anslet.roles.index') }}">Cancel</a>
                <button type="submit">{{ $role ? 'Save changes' : 'Add role' }}</button>
            </div>
        </form>
    </div>
@endsection
