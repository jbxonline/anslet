@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    <div class="title section-title">
        <h1>
            @include('anslet::icon', ['type' => $section->type])
            {{ $section->name }}
        </h1>
    </div>

    @isset($profile)
        @include('anslet::sections.profile-prompt')
    @endisset
@endsection
