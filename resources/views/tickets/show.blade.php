@use('Anslet\Enums\TicketRole')
@use('Anslet\Models\TicketMessage')
@use('Anslet\Support\FontAwesome')
@use('Anslet\TicketEmail\TicketEmail')
@extends('anslet::layout')

@section('title', $ticket->title)

@section('content')
    @php
        $latestUrl = route('anslet.tickets.show', [$section, $ticket]);
        $action = match (true) {
            $ticket->closed_at !== null => $role === TicketRole::Poster ? 'reopen' : null,
            $canReply => 'close',
            $ticket->assignee_id === null => 'assign',
            default => null,
        };
    @endphp
    <div class="topic">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('anslet.sections.show', $section) }}">{{ $section->name }}</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('anslet.sections.show', [$section, 'box' => $box]) }}">{{ $role->boxes()[$box] }}</a>
            <span aria-hidden="true">/</span>
            <span>#{{ $ticket->id }}</span>
        </nav>
        <div class="title">
            <div>
                <h1>{{ $ticket->title }}</h1>
                <p class="forum-audience">
                    <span class="status {{ $ticket->closed_at ? '' : 'published' }}">{{ $ticket->closed_at ? 'Closed' : 'Open' }}</span>
                    @if ($ticket->assignee_id !== null)
                        Assigned to {{ $ticket->assignee_id === (string) auth()->id() ? 'you' : ($authors->get($ticket->assignee_id)?->label() ?? 'an agent') }}
                    @elseif (! $ticket->closed_at)
                        Waiting for an agent
                    @endif
                </p>
            </div>
            @if ($action)
                <form method="post" action="{{ route('anslet.tickets.update', [$section, $ticket]) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="context" value="{{ $context }}">
                    <button class="button {{ $action === 'close' ? 'secondary' : '' }}" name="action" value="{{ $action }}">
                        {{ ['assign' => 'Assign to me', 'close' => 'Close ticket', 'reopen' => 'Reopen ticket'][$action] }}
                    </button>
                </form>
            @endif
        </div>
        <section class="panel" aria-label="Ticket conversation">
            @if ($role === TicketRole::Admin && ! $ticket->closed_at)
                @include('anslet::tickets.assignment')
            @endif
            @include('anslet::sections.message-history')
            <div class="ticket-conversation">
                @foreach ($messages as $entry)
                    @php
                        $system = $entry->user_id === null;
                        $author = $authors->get($entry->user_id);
                        $name = $system ? 'System' : ($author?->label() ?? 'Member');
                    @endphp
                    <article class="forum-message" id="message-{{ $entry->id }}">
                        @if ($system)
                            <span class="avatar">{{ FontAwesome::svg(null, 'clock') }}</span>
                        @else
                            @include('anslet::avatar', ['avatar' => $author?->avatar])
                        @endif
                        <div>
                            <header>
                                <strong>{{ $name }}</strong>
                                @unless ($system)
                                    <span>{{ $entry->user_id === $ticket->poster_id ? 'Poster' : 'Agent' }}</span>
                                @endunless
                                <time datetime="{{ $entry->created_at->toAtomString() }}">{{ $entry->created_at->format('M j, Y · H:i') }}</time>
                            </header>
                            <div class="markdown" dir="auto">{{ $markdown->render($entry->body) }}</div>
                        </div>
                    </article>
                @endforeach
            </div>
            @if ($ticket->closed_at)
                <p class="topic-closed">Closed on {{ $ticket->closed_at->format('M j, Y · H:i') }}.
                    {{ $role === TicketRole::Poster ? 'Reopening shares the full conversation with all agents in this section.' : 'Only the original poster can reopen this ticket.' }}</p>
            @elseif (! $canReply)
                <p class="topic-closed">{{ $ticket->assignee_id === null ? 'Assign this ticket to yourself to reply or close it.' : 'Only the assigned agent and the poster can reply or close this ticket.' }}</p>
            @elseif (! $page->onFirstPage())
                <p class="topic-closed"><a href="{{ $latestUrl }}#reply">Go to the latest messages to reply</a></p>
            @else
                <form id="reply" class="ticket-reply" method="post" action="{{ route('anslet.tickets.reply', [$section, $ticket]) }}">
                    @csrf
                    <input type="hidden" name="context" value="{{ $context }}">
                    <x-anslet::editor name="message" label="Reply" toolbar="fixed" preset="faq" :value="old('message')" rows="4"
                                      :maxlength="TicketMessage::MAX_LENGTH" placeholder="Write a reply…" />
                    @if ($role !== TicketRole::Poster && TicketEmail::available() && $section->ticketSettings->email_enabled)
                        <p class="hint">The customer will also receive this reply by email.</p>
                    @endif
                    <button type="submit">Send reply</button>
                </form>
            @endif
        </section>
    </div>
@endsection
