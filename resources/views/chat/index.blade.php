@use('Anslet\Http\Middleware\EnsureAdmin')
@use('Anslet\Models\ChatMessage')
@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    @unless ($profile->isComplete())
        @include('anslet::sections.profile-prompt')
    @endunless
    @php
        $settings = $section->chatSettings;
        $channelUrl = route('anslet.sections.show', $section);
    @endphp
    <section class="panel channel" aria-labelledby="channel-name">
        <header class="panel-head">
            @include('anslet::icon', ['type' => $section->type, 'chatVisibility' => $settings?->visibility])
            <div>
                <h1 id="channel-name">{{ $section->name }}</h1>
                <p class="hint">
                    @if ($settings?->visibility === 'public')
                        Public channel · Visible to signed-in users
                    @elseif ($settings?->visibility === 'private')
                        Private channel · {{ $settings->roles ? 'Visible to admins and selected roles' : 'Admins only' }}
                    @else
                        Visible to everyone with access to this channel
                    @endif
                </p>
            </div>
            @if (EnsureAdmin::allowed(auth()->user()))
                <a class="section-settings" href="{{ route('anslet.sections.edit', $section) }}" aria-label="Channel settings" title="Channel settings">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                        <path d="M3 7h4m5 0h9M3 17h9m5 0h4"/><circle cx="9.5" cy="7" r="2.5"/><circle cx="14.5" cy="17" r="2.5"/>
                    </svg>
                </a>
            @endif
        </header>
        <div id="conversation">
            @include('anslet::sections.message-history', ['latestUrl' => $channelUrl])
            <div id="messages" role="log" tabindex="0" aria-label="Messages">
                @if ($messages->isEmpty())
                    <div class="empty">
                        @include('anslet::icon', ['type' => $section->type])
                        <h2>No messages yet</h2>
                        <p>Send the first message in {{ $section->name }}.</p>
                    </div>
                @else
                    @include('anslet::chat.messages')
                @endif
            </div>
            <button type="button" id="new-messages" hidden>New messages ↓</button>
        </div>
        @if ($page->onFirstPage())
            @php($body = old('message'))
            <form id="reply" method="post" action="{{ route('anslet.chat.store', $section) }}">
                @csrf
                <input type="hidden" name="context" value="{{ $context }}">
                <div class="composer">
                    <textarea name="message" id="message" rows="1" maxlength="{{ ChatMessage::MAX_LENGTH }}" required
                              aria-label="Message {{ $section->name }}" aria-describedby="composer-hints send-status"
                              placeholder="Message {{ $section->name }}">{{ is_string($body) ? $body : '' }}</textarea>
                    <button type="submit" aria-label="Send message" title="Send message">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
                            <path d="m3 3 18 9-18 9 3-9zM6 12h15"/>
                        </svg>
                        <span>Send</span>
                    </button>
                </div>
                <p id="send-status" class="error" role="status">{{ $errors->first('message') }}</p>
                <p class="hint" id="composer-hints">
                    <span>Markdown supported · Type @ to mention</span>
                    <span id="send-hint" hidden>Enter to send · Shift + Enter for a new line</span>
                </p>
            </form>
            @include('anslet::sections.mention-picker')
            @include('anslet::sections.conversation-script')
        @else
            <p class="topic-closed"><a href="{{ $channelUrl }}#reply">Go to the latest messages to send a message</a></p>
        @endif
    </section>
@endsection
