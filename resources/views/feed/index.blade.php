@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    <div class="feed">
        <div class="title section-title">
            <div>
                <h1>
                    @include('anslet::icon', ['type' => $section->type])
                    {{ $section->name }}
                </h1>
                <p class="forum-audience">
                    @if ($feed?->visibility === 'public')
                        Public feed · Visible to signed-in users
                    @else
                        Private feed · {{ $feed?->roles ? 'Visible to admins and selected roles' : 'Admins only' }}
                    @endif
                </p>
            </div>
            @if ($feed)
                <span class="channel-name">#{{ $feed->channel }}</span>
            @endif
        </div>
        @if (! $thread && $entries->onFirstPage())
            <a id="new-updates" href="{{ route('anslet.sections.show', $section) }}" hidden>Show new updates ↑</a>
        @endif
        <div class="feed-layout">
            <section class="panel timeline" aria-label="Updates" data-url="{{ route('anslet.feed.updates', $section) }}">
                @include('anslet::feed.timeline')
            </section>
            @if ($thread)
                @include('anslet::feed.thread')
            @endif
        </div>
        @include('anslet::feed.script')
    </div>
@endsection
