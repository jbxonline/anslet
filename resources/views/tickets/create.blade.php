@use('Anslet\Models\TicketMessage')
@use('Anslet\TicketEmail\TicketEmail')
@extends('anslet::layout')

@section('title', 'New ticket')

@section('content')
    @php($title = old('title'))
    <div class="faq-editor">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('anslet.sections.show', $section) }}">{{ $section->name }}</a>
        </nav>
        <div class="title"><h1>New ticket</h1></div>
        <form class="panel" method="post" action="{{ route('anslet.tickets.store', $section) }}">
            @csrf
            <input type="hidden" name="context" value="{{ $context }}">
            <label for="title">Ticket title</label>
            <input type="text" id="title" name="title" maxlength="160" required placeholder="What do you need help with?"
                   value="{{ is_string($title) ? $title : '' }}" @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
            <x-anslet::form-error name="title" />
            <x-anslet::editor name="message" label="Message" toolbar="fixed" preset="faq" :value="old('message')" rows="7"
                              :maxlength="TicketMessage::MAX_LENGTH" placeholder="Describe what happened and what you expected…" />
            <p class="forum-audience">Only you and the support team can see this ticket. Leave out passwords and other secrets.</p>
            @if (TicketEmail::available() && $section->ticketSettings->email_enabled)
                <p class="hint">We’ll email updates and agent replies to your account address. You can reply by email or here.</p>
            @endif
            <div class="form-actions">
                <a href="{{ route('anslet.sections.show', $section) }}">Cancel</a>
                <button type="submit">Submit ticket</button>
            </div>
        </form>
    </div>
@endsection
