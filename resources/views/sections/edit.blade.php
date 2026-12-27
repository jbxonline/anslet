@use('Anslet\Enums\SectionType')
@extends('anslet::layout')

@section('title', 'Section settings')

@section('content')
    <div class="section-editor">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <span>{{ $section->name }}</span>
        </nav>
        <div class="title section-title">
            <h1>Section settings</h1>
        </div>

        <form class="panel" method="post" action="{{ route('anslet.sections.update', $section) }}">
            @csrf
            @method('PUT')
            @include('anslet::sections.fields')

            <div class="section-options">
                <div>
                    @php($currentType = $hasContent || $settings ? $section->type->value : old('type', $section->type->value))
                    <label for="type">Section type</label>
                    <select id="type" name="type" @disabled($hasContent || $settings)
                            @error('type') aria-invalid="true" aria-describedby="type-error" @enderror>
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}" @selected($currentType === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    @error('type')
                        <p class="error" id="type-error">{{ $message }}</p>
                    @enderror
                    @if ($hasContent)
                        <p class="hint">The type is fixed while this section contains content.</p>
                    @endif
                </div>
                <div>
                    @php($position = $settings ? 0 : old('position', $section->position))
                    <label for="position">Display position</label>
                    <input id="position" name="position" type="number" required min="{{ $minPosition }}" max="2147483647" @disabled($settings)
                           value="{{ is_numeric($position) ? $position : '' }}"
                           @error('position') aria-invalid="true" aria-describedby="position-error" @enderror>
                    @error('position')
                        <p class="error" id="position-error">{{ $message }}</p>
                    @enderror
                    <p class="hint">{{ $settings ? 'Support Home always appears first.' : ($minPosition ? 'Position 0 is reserved for Support Home.' : 'Lower numbers appear first.') }}</p>
                </div>
            </div>

            @include('anslet::sections.audience')
            @includeWhen($settings, 'anslet::sections.home-settings')
            @includeWhen(! $settings && (! $hasContent || $section->type === SectionType::Forum), 'anslet::sections.forum-settings')
            @includeWhen(! $settings && (! $hasContent || $section->type === SectionType::SystemFeed), 'anslet::sections.feed-settings')
            <div class="form-actions">
                <a href="{{ route('anslet.dashboard') }}">Cancel</a>
                <button type="submit">Save changes</button>
            </div>
        </form>
    </div>
@endsection
