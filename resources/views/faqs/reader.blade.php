@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    <div class="title section-title">
        <h1>@include('anslet::icon', ['type' => $section->type]) {{ $section->name }}</h1>
    </div>
    <section class="panel faq-list" aria-label="Frequently asked questions">
        @forelse ($faqs as $faq)
            @include('anslet::faqs.question')
        @empty
            <div class="empty"><h2>No questions yet</h2></div>
        @endforelse
    </section>
@endsection
