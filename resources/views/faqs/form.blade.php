@extends('anslet::layout')
@use('Anslet\Support\FaqAnswer')

@section('title', $faq->exists ? 'Edit FAQ' : 'Add FAQ')

@section('content')
    @php
        $question = old('question', $faq->question);
        $answer = old('answer', $faq->answer);
    @endphp
    <div class="faq-editor">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('anslet.sections.show', $section) }}">{{ $section->name }}</a>
        </nav>
        <div class="title faq-title">
            <h1>@yield('title')</h1>
        </div>
        <form class="panel" method="post"
              action="{{ $faq->exists ? route('anslet.faqs.update', [$section, $faq]) : route('anslet.faqs.store', $section) }}">
            @csrf
            @if ($faq->exists)
                @method('PUT')
            @endif
            <label for="question">Question</label>
            <input id="question" name="question" type="text" required maxlength="255"
                   placeholder="e.g. How do I update my billing details?" value="{{ is_string($question) ? $question : '' }}"
                   @error('question') aria-invalid="true" aria-describedby="question-error" @enderror>
            <x-anslet::form-error name="question" />
            <x-anslet::editor name="answer" label="Answer" toolbar="fixed" preset="faq" :source-mode="true" :value="$answer"
                              rows="10" :maxlength="FaqAnswer::MAX_LENGTH" aria-describedby="answer-help" />
            <p id="answer-help" class="hint">{{ $faq->is_published ? 'Saving updates the published answer immediately.' : 'This FAQ stays private until you publish it from the list.' }}</p>
            <div class="form-actions">
                <a href="{{ route('anslet.faqs.index', $section) }}">Cancel</a>
                <button type="submit">{{ $faq->exists ? 'Save changes' : 'Save draft' }}</button>
            </div>
        </form>
    </div>
@endsection
