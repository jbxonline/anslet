@extends('anslet::layout')

@section('title', 'Reported messages')

@section('content')
    <div class="topic">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('anslet.sections.show', $section) }}">{{ $section->name }}</a>
        </nav>
        <div class="title"><h1>Reported messages</h1></div>
        @if (session()->has('anslet.forum'))
            <p class="notice" role="status">{{ session('anslet.forum') }}</p>
        @endif
        <section class="panel" aria-label="Pending reports">
            @forelse ($messages as $entry)
                <article class="reported-message">
                    <h2>
                        <a href="{{ route('anslet.topics.show', [$section, $entry->topic, 'message' => $entry->id]) }}#message-{{ $entry->id }}">{{ $entry->topic->title }}</a>
                    </h2>
                    <p class="hint">{{ $authors->get($entry->user_id)?->label() ?? 'Member' }} · {{ $entry->created_at->format('M j, Y · H:i') }}</p>
                    <div class="markdown" dir="auto">{{ $markdown->render($entry->body) }}</div>
                    <details open>
                        <summary>{{ $entry->reports->count() }} {{ $entry->reports->count() === 1 ? 'report' : 'reports' }}</summary>
                        @foreach ($entry->reports as $report)
                            <p dir="auto">{{ $report->reason ?? 'No reason provided.' }}</p>
                        @endforeach
                    </details>
                    <form class="topic-controls" method="post" action="{{ route('anslet.topics.moderate', [$section, $entry->topic, $entry]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="from_reports" value="1">
                        <button class="button secondary" name="action" value="dismiss">Dismiss reports</button>
                        <button class="button danger" name="action" value="hide">Hide message</button>
                    </form>
                </article>
            @empty
                <div class="empty">
                    @include('anslet::empty')
                    <h2>No pending reports</h2>
                </div>
            @endforelse
            @if ($messages->hasPages())
                <nav class="library-pages" aria-label="Report pages">
                    @if ($messages->previousPageUrl())
                        <a href="{{ $messages->previousPageUrl() }}">Previous</a>
                    @endif
                    <span>Page {{ $messages->currentPage() }} of {{ $messages->lastPage() }}</span>
                    @if ($messages->nextPageUrl())
                        <a href="{{ $messages->nextPageUrl() }}">Next</a>
                    @endif
                </nav>
            @endif
        </section>
    </div>
@endsection
