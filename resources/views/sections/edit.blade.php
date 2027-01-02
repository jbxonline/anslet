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
                    @include('anslet::sections.type-select')
                </div>
                <div>
                    @php($position = $settings ? 0 : old('position', $section->position))
                    <label for="position">Display position</label>
                    <input id="position" name="position" type="number" required min="{{ $minPosition }}" max="2147483647" @disabled($settings)
                           value="{{ is_numeric($position) ? $position : '' }}"
                           aria-describedby="{{ $errors->has('position') ? 'position-help position-error' : 'position-help' }}"
                           @error('position') aria-invalid="true" @enderror>
                    <x-anslet::form-error name="position" />
                    <p id="position-help" class="hint">{{ $settings ? 'Support Home always appears first.' : ($minPosition ? 'Position 0 is reserved for Support Home.' : 'Lower numbers appear first.') }}</p>
                </div>
            </div>

            @include('anslet::sections.navigation')
            @includeUnless($hasContent && $section->type === SectionType::SupportTickets, 'anslet::sections.audience')
            @includeWhen($settings, 'anslet::sections.home-settings')
            @includeWhen(! $settings && (! $hasContent || $section->type->usesArticles()), 'anslet::sections.knowledge-base-settings')
            @includeWhen(! $settings && (! $hasContent || $section->type === SectionType::Forum), 'anslet::sections.forum-settings')
            @includeWhen(! $settings && (! $hasContent || $section->type === SectionType::SupportTickets), 'anslet::sections.ticket-settings')
            @includeWhen(! $settings && (! $hasContent || $section->type === SectionType::Channel), 'anslet::sections.channel-settings')
            @includeWhen(! $settings && (! $hasContent || $section->type === SectionType::DirectMessages), 'anslet::sections.direct-message-settings')
            <div class="form-actions">
                <a href="{{ route('anslet.dashboard') }}">Cancel</a>
                <button type="submit">Save changes</button>
            </div>
        </form>
    </div>
@endsection
