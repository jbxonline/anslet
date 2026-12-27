@extends('anslet::layout')

@section('title', 'Dashboard')

@section('content')
    <div class="title">
        <h1>Dashboard</h1>
        <div class="dashboard-actions">
            @if ($canManageRoles)
                <a class="button" href="{{ route('anslet.roles.index') }}">Roles</a>
            @endif
            <a href="#add-section">+ Add section</a>
        </div>
    </div>

    <div class="columns">
        @include('anslet::section-list')

        <form class="panel" id="add-section" method="post" action="{{ route('anslet.sections.store') }}" aria-labelledby="add-title">
            @csrf
            <h2 id="add-title">Add section</h2>
            <label for="name">Section name</label>
            <input id="name" name="name" type="text" required maxlength="100"
                   placeholder="e.g. Getting started" value="{{ is_string(old('name')) ? old('name') : '' }}"
                   @error('name') aria-invalid="true" aria-describedby="name-error" autofocus @enderror>
            @error('name')
                <p class="error" id="name-error">{{ $message }}</p>
            @enderror
            <fieldset @error('type') aria-describedby="type-error" @enderror>
                <legend>Section type</legend>
                @foreach ($types as $type)
                    <label class="choice">
                        @include('anslet::icon', ['type' => $type])
                        {{ $type->label() }}
                        <input type="radio" name="type" required value="{{ $type->value }}" @checked(old('type') === $type->value)>
                    </label>
                @endforeach
                @error('type')
                    <p class="error" id="type-error">{{ $message }}</p>
                @enderror
            </fieldset>
            <button type="submit">
                <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true">
                    <path d="M9 3v12M3 9h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
                Add section
            </button>
        </form>
    </div>
@endsection
