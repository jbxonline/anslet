@use('Anslet\Models\ForumMessage')
@extends('anslet::layout')

@section('title', 'New topic')

@section('content')
    @php($title = old('title'))
    @php($body = old('message'))
    <div class="faq-editor">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('anslet.sections.show', $section) }}">{{ $section->name }}</a>
        </nav>
        <div class="title"><h1>New topic</h1></div>
        <form class="panel topic-editor" method="post" action="{{ route('anslet.topics.store', $section) }}">
            @csrf
            <input type="hidden" name="context" value="{{ $context }}">
            <label for="title">Topic title</label>
            <input type="text" id="title" name="title" required maxlength="160" value="{{ is_string($title) ? $title : '' }}"
                   @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
            <x-anslet::form-error name="title" />
            <x-anslet::editor name="message" label="Opening message" :value="$body" rows="6"
                              :maxlength="ForumMessage::MAX_LENGTH" placeholder="Type @ to mention someone" />
            <p class="forum-audience">@include('anslet::sections.audience-label', ['kind' => 'forum'])</p>
            @if ($admin)
                <label class="section-active">
                    <input type="checkbox" name="is_pinned" value="1" @checked(old('is_pinned'))
                           @error('is_pinned') aria-invalid="true" aria-describedby="is-pinned-error" @enderror>
                    Pin topic
                </label>
                <x-anslet::form-error name="is_pinned" />
                <p class="hint">Keep this topic at the top of the active list.</p>
                <label class="section-active">
                    <input type="checkbox" name="is_read_only" value="1" @checked(old('is_read_only'))
                           @error('is_read_only') aria-invalid="true" aria-describedby="is-read-only-error" @enderror>
                    Read-only
                </label>
                <x-anslet::form-error name="is_read_only" />
                <p class="hint">Keep the topic visible and close replies for everyone.</p>
                <label class="section-active">
                    <input type="checkbox" name="is_archived" value="1" @checked(old('is_archived'))
                           @error('is_archived') aria-invalid="true" aria-describedby="is-archived-error" @enderror>
                    Archive topic
                </label>
                <x-anslet::form-error name="is_archived" />
                <p class="hint">Put the topic in Archived and close replies until it’s restored.</p>
            @endif
            <div class="form-actions">
                <a href="{{ route('anslet.sections.show', $section) }}">Cancel</a>
                <button type="submit">Create topic</button>
            </div>
        </form>
        @include('anslet::sections.mention-picker')
    </div>
@endsection
