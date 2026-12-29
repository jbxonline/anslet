@use('Anslet\Enums\TicketRole')
@extends('anslet::layout')

@section('title', $role->boxes()[$box].' · '.$section->name)

@section('content')
    <div class="forum-list">
        <nav class="breadcrumbs" aria-label="Breadcrumb">{{ $section->name }}</nav>
        <div class="title section-title">
            <div>
                <h1>@include('anslet::icon', ['source' => $section]) {{ $role->boxes()[$box] }}</h1>
                <p class="forum-audience">{{ match ($box) {
                    'inbox' => 'Claim a ticket to move it to My tickets and reply.',
                    'assigned' => 'Open tickets assigned to any agent.',
                    'closed' => $role === TicketRole::Poster ? 'Reopen a ticket if you still need help.' : 'Only the original poster can reopen a ticket.',
                    default => $role === TicketRole::Poster ? 'Only you and the support team can see your tickets.' : 'Open tickets assigned to you.',
                } }}</p>
            </div>
            @if ($role === TicketRole::Poster)
                <a class="button" href="{{ route('anslet.tickets.create', $section) }}">+ New ticket</a>
            @endif
        </div>
        <section class="panel" aria-label="{{ $role->boxes()[$box] }}">
            <nav class="ticket-tabs forum-tabs" aria-label="Ticket lists">
                @foreach ($role->boxes() as $key => $label)
                    <a href="{{ route('anslet.sections.show', [$section, 'box' => $key]) }}" @if ($key === $box) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            @if ($agents !== null)
                <form class="ticket-filter" method="get" action="{{ route('anslet.sections.show', $section) }}">
                    <input type="hidden" name="box" value="{{ $box }}">
                    <label for="agent">Agent</label>
                    <select name="agent" id="agent">
                        <option value="">All agents</option>
                        @foreach ($agents as $id => $name)
                            <option value="{{ $id }}" @selected((string) $id === $agent)>{{ $name }}</option>
                        @endforeach
                    </select>
                    <button class="button secondary" type="submit">Filter</button>
                </form>
            @endif
            @forelse ($tickets as $ticket)
                @php
                    $author = $authors->get($ticket->poster_id);
                    $name = $author?->label() ?? 'Member';
                @endphp
                <a class="topic-row ticket-row" href="{{ route('anslet.tickets.show', [$section, $ticket]) }}">
                    @include('anslet::avatar', ['avatar' => $author?->avatar])
                    <div>
                        <h2>{{ $ticket->title }}</h2>
                        <div class="topic-meta">
                            <span>#{{ $ticket->id }}</span>
                            @if ($role !== TicketRole::Poster)
                                <span>{{ $name }}</span>
                            @endif
                            @if ($agents !== null)
                                <span>{{ $ticket->assignee_id === null ? 'Unassigned' : 'Assigned to '.$agents->get($ticket->assignee_id) }}</span>
                            @elseif ($role === TicketRole::Poster && ! $ticket->closed_at)
                                <span>{{ $ticket->assignee_id === null ? 'Waiting for an agent' : 'In progress' }}</span>
                            @endif
                            @unless ($ticket->is_read)
                                <span class="status unread">Unread</span>
                            @endunless
                        </div>
                    </div>
                    <time datetime="{{ $ticket->updated_at->toAtomString() }}" title="{{ $ticket->updated_at->toDayDateTimeString() }}">
                        {{ $ticket->updated_at->isAfter(now()->subMinute()) ? 'Just now' : $ticket->updated_at->diffForHumans() }}
                    </time>
                </a>
            @empty
                <div class="empty">
                    @include('anslet::empty')
                    <h2>{{ match ($box) {
                        'inbox' => 'Your inbox is empty',
                        'assigned' => 'No assigned tickets',
                        'closed' => 'No closed tickets',
                        default => 'No open tickets',
                    } }}</h2>
                    @if ($box === 'inbox')
                        <p>New and reopened tickets will appear here.</p>
                    @elseif ($box === 'mine' && $role !== TicketRole::Poster)
                        <p>Choose “Assign to me” on a ticket in your inbox to get started.</p>
                    @endif
                </div>
            @endforelse
            @if ($tickets->hasPages())
                <nav class="library-pages" aria-label="Ticket pages">
                    @if ($tickets->previousPageUrl())
                        <a href="{{ $tickets->previousPageUrl() }}">Previous</a>
                    @endif
                    <span>Page {{ $tickets->currentPage() }}</span>
                    @if ($tickets->nextPageUrl())
                        <a href="{{ $tickets->nextPageUrl() }}">Next</a>
                    @endif
                </nav>
            @endif
        </section>
    </div>
@endsection
