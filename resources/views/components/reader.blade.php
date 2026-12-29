@props(['section', 'title'])
@use('Anslet\Models\Section')
@php /** @var Section $section */ @endphp
@if ($layout = $section->layoutComponent())
    <x-dynamic-component :component="$layout" :title="$title">
        @include('anslet::reader.stylesheets')
        <div class="anslet" data-section="{{ $section->type->value }}">
            @isset($sidebar)
                <div class="anslet-docs">
                    {{ $sidebar }}
                    <div class="anslet-page">{{ $slot }}</div>
                </div>
            @else
                {{ $slot }}
            @endisset
        </div>
    </x-dynamic-component>
@else
    @section('title', $title)
    @isset($sidebar)
        @section('styles')
            @include('anslet::documentation.contents')
            @include('anslet::documentation.styles')
        @endsection
        @section('sidebar')
            {{ $sidebar }}
        @endsection
    @endisset
    @section('content')
        {{ $slot }}
    @endsection
    @include('anslet::layout')
@endif
