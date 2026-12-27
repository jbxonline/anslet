@use('Anslet\Http\Middleware\EnsureAdmin')
@use('Anslet\Models\ChatMessage')
@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    @includeWhen($profile && ! $profile->isComplete(), 'anslet::sections.profile-prompt')
    @php
        $channelUrl = route('anslet.sections.show', $section);
    @endphp
    <section class="panel channel" aria-labelledby="channel-name">
        <header class="panel-head">
            @include('anslet::icon', ['type' => $section->type, 'chatVisibility' => $section->visibility?->value])
            <div>
                <h1 id="channel-name">{{ $section->name }}</h1>
                <p class="hint">@include('anslet::sections.audience-label', ['kind' => 'channel'])</p>
            </div>
            @if (EnsureAdmin::allowed(auth()->user()))
                <a class="section-settings" href="{{ route('anslet.sections.edit', $section) }}" aria-label="Channel settings" title="Channel settings">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                        <path d="M3 7h4m5 0h9M3 17h9m5 0h4"/><circle cx="9.5" cy="7" r="2.5"/><circle cx="14.5" cy="17" r="2.5"/>
                    </svg>
                </a>
            @endif
        </header>
        @include('anslet::chat.conversation')
        @if (! $profile)
            <p class="topic-closed">Sign in to send messages.</p>
        @elseif ($page->onFirstPage())
            @php($body = old('message'))
            <form id="reply" method="post" action="{{ route('anslet.chat.store', $section) }}">
                @csrf
                <input type="hidden" name="context" value="{{ $context }}">
                <div class="composer" data-control>
                    <x-anslet::editor name="message" preset="compact" :value="$body" rows="1" :maxlength="ChatMessage::MAX_LENGTH"
                                      aria-label="Message {{ $section->name }}" aria-describedby="composer-hints send-status"
                                      placeholder="Message {{ $section->name }}" />
                    <button type="submit" aria-label="Send message" title="Send message">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
                            <path d="m3 3 18 9-18 9 3-9zM6 12h15"/>
                        </svg>
                        <span>Send</span>
                    </button>
                </div>
                <x-anslet::form-error name="message" />
                <p id="send-status" class="error" role="status"></p>
                <p class="hint" id="composer-hints">
                    <span>Type @ to mention someone</span>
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
