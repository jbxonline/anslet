@extends('anslet::layout')

@section('title', 'Delete FAQ')

@section('content')
    <div class="faq-editor">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('anslet.dashboard') }}">Dashboard</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('anslet.faqs.index', $section) }}">{{ $section->name }}</a>
        </nav>
        <div class="title faq-title">
            <h1>Delete FAQ?</h1>
        </div>
        <form class="panel" method="post" action="{{ route('anslet.faqs.destroy', [$section, $faq]) }}">
            @csrf
            @method('DELETE')
            <h2>{{ $faq->question }}</h2>
            <p>This permanently removes the question and its answer. You can’t undo this action.</p>
            <div class="form-actions">
                <a href="{{ route('anslet.faqs.index', $section) }}">Cancel</a>
                <button class="danger" type="submit">Delete FAQ</button>
            </div>
        </form>
    </div>
@endsection
