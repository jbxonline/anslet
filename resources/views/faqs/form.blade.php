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
            <a href="{{ route('anslet.dashboard') }}">Dashboard</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('anslet.faqs.index', $section) }}">{{ $section->name }}</a>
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
            @error('question')
                <p class="error" id="question-error">{{ $message }}</p>
            @enderror
            <label for="answer" id="answer-label">Answer</label>
            <textarea id="answer" name="answer" rows="10" required maxlength="{{ FaqAnswer::MAX_LENGTH }}"
                      @error('answer') aria-invalid="true" aria-describedby="answer-error" @enderror>{{ is_string($answer) ? $answer : '' }}</textarea>
            <div id="editor" hidden>
                <div class="tools" role="group" aria-label="Answer formatting">
                    <button type="button" data-format="B" title="Bold" aria-label="Bold" aria-pressed="false"><b>B</b></button>
                    <button type="button" data-format="I" title="Italic" aria-label="Italic" aria-pressed="false"><i>I</i></button>
                    <button type="button" data-format="UL" title="Bulleted list" aria-label="Bulleted list" aria-pressed="false">
                        <svg aria-hidden="true" viewBox="0 0 20 20"><path d="M7 5h10M7 10h10M7 15h10M3 5h.3M3 10h.3M3 15h.3"/></svg>
                    </button>
                    <button type="button" data-format="OL" title="Numbered list" aria-label="Numbered list" aria-pressed="false">
                        <svg aria-hidden="true" viewBox="0 0 20 20"><path d="M8 6h9M8 14h9M3 4l1-.5V8M2.5 12a1.5 1.5 0 0 1 3 0c0 1-2 2-3 4h3"/></svg>
                    </button>
                    <button type="button" data-format="A" title="Link" aria-label="Link" aria-haspopup="dialog">
                        <svg aria-hidden="true" viewBox="0 0 20 20"><path d="m8 6 2-2a4.25 4.25 0 0 1 6 6l-2 2a4.25 4.25 0 0 1-6 0m4 2-2 2a4.25 4.25 0 0 1-6-6l2-2a4.25 4.25 0 0 1 6 0"/></svg>
                    </button>
                </div>
                <div id="answer-body" class="answer" data-tags="{{ implode(' ', FaqAnswer::TAGS) }}"
                     role="textbox" aria-multiline="true" aria-required="true"
                     aria-labelledby="answer-label" @error('answer') aria-invalid="true" aria-describedby="answer-error" @enderror></div>
            </div>
            @error('answer')
                <p class="error" id="answer-error">{{ $message }}</p>
            @enderror
            <p class="hint">{{ $faq->is_published ? 'Saving updates the published answer immediately.' : 'This FAQ stays private until you publish it from the list.' }}</p>
            <div class="form-actions">
                <a href="{{ route('anslet.faqs.index', $section) }}">Cancel</a>
                <button type="submit">{{ $faq->exists ? 'Save changes' : 'Save draft' }}</button>
            </div>
        </form>
    </div>
    <dialog id="link-dialog" aria-labelledby="link-title">
        <form method="dialog">
            <h2 id="link-title">Insert link</h2>
            <label for="link-url">Link address</label>
            <input type="url" id="link-url" required pattern="https?://.+|mailto:.+" placeholder="https://example.com" autofocus>
            <p class="hint">Enter a full web address or a mailto: link.</p>
            <div class="form-actions">
                <button type="button" class="danger" id="remove-link">Remove link</button>
                <button type="button" id="cancel-link">Cancel</button>
                <button type="submit" value="apply">Apply</button>
            </div>
        </form>
    </dialog>
    <script src="{{ route('anslet.faqs.editor') }}" defer></script>
@endsection
