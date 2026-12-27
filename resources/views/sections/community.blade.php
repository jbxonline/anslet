@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    <div class="title section-title">
        <h1>
            @include('anslet::icon', ['source' => $section])
            {{ $section->name }}
        </h1>
    </div>

    @include('anslet::sections.profile-prompt')
@endsection
