@use('Anslet\Http\Middleware\EnsureAdmin')
@use('Anslet\Support\Realtime')
@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    @php($realtime = Realtime::options() !== null)
    <section class="panel direct-directory" aria-labelledby="direct-title">
        <header class="panel-head">
            @include('anslet::icon', ['source' => $section])
            <div class="channel-title">
                <h1 id="direct-title">{{ $section->name }}</h1>
                <p class="hint">Choose someone to start a private conversation.</p>
            </div>
            @if (EnsureAdmin::allowed(auth()->user()))
                <a href="{{ route('anslet.sections.edit', $section) }}">Settings</a>
            @endif
        </header>
        @include('anslet::direct.search')
    </section>
@endsection
