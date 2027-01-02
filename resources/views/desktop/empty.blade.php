@use('Anslet\Enums\SectionNavigation')
@use('Anslet\Http\RootRedirect')
@extends('anslet::layout', ['navigation' => SectionNavigation::Hidden])

@section('title', 'Connected')
@section('content')
    <div class="section-editor">
        <div class="title"><h1>Connected to {{ request()->getHost() }}</h1></div>
        <div class="panel empty">
            @include('anslet::empty')
            <h2>No sections available</h2>
            <p>Ask an administrator to create a section or give your account access.</p>
            <p><a href="{{ route(RootRedirect::NAME) }}">Check again</a></p>
        </div>
    </div>
@endsection
