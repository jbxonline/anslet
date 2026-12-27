@use('Anslet\Enums\SectionType')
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
            @include('anslet::sections.fields', ['section' => null])
            <fieldset @error('type') aria-describedby="type-error" @enderror>
                <legend>Section type</legend>
                @foreach ($types as $type)
                    @if ($type === SectionType::SupportHome && $home)
                        <a class="choice home-settings" href="{{ route('anslet.sections.edit', $home) }}">
                            @include('anslet::icon', ['type' => $type])
                            Support Home settings
                        </a>
                        @continue
                    @endif
                    <label class="choice">
                        @include('anslet::icon', ['type' => $type])
                        <span>{{ $type->label() }}
                            @if ($type === SectionType::SupportHome)
                                <small>Always first · One per installation</small>
                            @endif
                        </span>
                        <input type="radio" name="type" required value="{{ $type->value }}" @checked(old('type') === $type->value)>
                    </label>
                @endforeach
                @error('type')
                    <p class="error" id="type-error">{{ $message }}</p>
                @enderror
            </fieldset>
            @include('anslet::sections.forum-settings', ['section' => null])
            @include('anslet::sections.chat-settings', ['section' => null])
            @include('anslet::sections.feed-settings', ['section' => null])
            <button type="submit">
                <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true">
                    <path d="M9 3v12M3 9h12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
                Add section
            </button>
        </form>
    </div>
    @unless ($home)
        <script>
            document.getElementById('name').addEventListener('input', event => delete event.target.dataset.suggested);
            document.querySelector('#add-section fieldset').addEventListener('change', event => {
                /** @type {HTMLInputElement} */
                const name = document.getElementById('name');
                if (!(event.target instanceof HTMLInputElement)) return;
                if (event.target.value === 'support_home' && !name.value.trim()) {
                    name.value = 'Support Home';
                    name.dataset.suggested = 'true';
                } else if (name.dataset.suggested && name.value === 'Support Home') {
                    name.value = '';
                }
            });
        </script>
    @endunless
@endsection
