@props(['title', 'layout' => 'layouts.site'])
@extends($layout)

@section('title', $title)
@section('content')
    {{ $slot }}
@endsection
