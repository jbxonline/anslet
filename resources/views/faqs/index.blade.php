@extends('anslet::layout')

@section('title', 'FAQs')

@section('content')
    <nav class="breadcrumbs" aria-label="Breadcrumb">
        @if ($section->layoutComponent())
            <a href="{{ route('anslet.sections.show', $section) }}">{{ $section->name }}</a>
        @else
            <span aria-current="page">{{ $section->name }}</span>
        @endif
    </nav>
    <div class="title section-title">
        <h1>FAQs <span class="count">{{ $faqs->count() }}</span></h1>
        <a class="button" href="{{ route('anslet.faqs.create', $section) }}">
            <span aria-hidden="true">+</span> Add FAQ
        </a>
    </div>

    <section class="panel faq-list" aria-label="Frequently asked questions">
        @if (session()->has('anslet.faq'))
            <p class="notice" role="status">{{ session('anslet.faq') }}</p>
        @endif
        @forelse ($faqs as $faq)
            <article class="faq-row" aria-label="{{ $faq->question }}">
                <details id="faq-{{ $faq->id }}" @if ($faq->is_published && request()->query('faq') === (string) $faq->id) open @endif>
                    <summary>{{ $faq->question }}</summary>
                    <div class="answer markdown">{{ $faq->formattedAnswer() }}</div>
                </details>
                <div class="faq-actions">
                    <span @class(['status', 'published' => $faq->is_published])>
                        {{ $faq->is_published ? 'Published' : 'Draft' }}
                    </span>
                    <a href="{{ route('anslet.faqs.edit', [$section, $faq]) }}">Edit</a>
                    <form method="post" action="{{ route('anslet.faqs.publication', [$section, $faq]) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" name="published" value="{{ $faq->is_published ? 0 : 1 }}">
                            {{ $faq->is_published ? 'Unpublish' : 'Publish' }}
                        </button>
                    </form>
                    <a class="danger" href="{{ route('anslet.faqs.delete', [$section, $faq]) }}">Delete</a>
                </div>
            </article>
        @empty
            <div class="empty">
                @include('anslet::empty')
                <h2>No FAQs yet</h2>
                <p>Add a question and answer, then publish it when you're ready.</p>
            </div>
        @endforelse
    </section>
@endsection
