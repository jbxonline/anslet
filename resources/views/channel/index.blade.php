@use('Anslet\Http\Middleware\EnsureAdmin')
@use('Anslet\Models\ChatMessage')
@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    @includeWhen($hasChat && $profile && ! $profile->isComplete(), 'anslet::sections.profile-prompt')
    @php
        $channelUrl = route('anslet.sections.show', $section);
        $latestUrl = $updatesOnly ? $channelUrl.'?updates=1' : $channelUrl;
        $live = ! $thread && $page->onFirstPage();
    @endphp
    <div class="feed-layout">
        <section class="panel channel timeline" aria-labelledby="channel-name">
            <header class="panel-head">
                @include('anslet::icon', ['source' => $section, 'chatVisibility' => $section->visibility?->value])
                <div class="channel-title">
                    <h1 id="channel-name">{{ ltrim($section->name, '#') }}</h1>
                    <p class="hint">@include('anslet::sections.audience-label', ['kind' => 'channel'])</p>
                </div>
                @if (($hasChat && $hasUpdates) || $updatesOnly)
                    <a class="updates-filter" href="{{ $updatesOnly ? $channelUrl : $channelUrl.'?updates=1' }}">
                        {{ $updatesOnly ? 'All messages' : 'Updates only' }}
                    </a>
                @endif
                @if (EnsureAdmin::allowed(auth()->user()))
                    <a class="section-settings" href="{{ route('anslet.sections.edit', $section) }}" aria-label="Channel settings" title="Channel settings">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                            <path d="M3 7h4m5 0h9M3 17h9m5 0h4"/><circle cx="9.5" cy="7" r="2.5"/><circle cx="14.5" cy="17" r="2.5"/>
                        </svg>
                    </a>
                @endif
            </header>
            <div id="{{ $thread ? 'timeline' : 'conversation' }}"
                 @if ($live) data-poll="{{ route('anslet.chat.messages', [$section] + request()->only('updates')) }}" data-context="{{ $context }}" @endif>
                @include('anslet::sections.message-history')
                <div id="{{ $thread ? 'timeline-messages' : 'messages' }}" role="log" tabindex="0" aria-label="Messages">
                    @if ($posts->isNotEmpty())
                        @include('anslet::channel.posts')
                    @else
                        <div class="empty">
                            @include('anslet::icon', ['source' => $section])
                            <h2>{{ $updatesOnly || ! $hasChat ? 'No updates yet' : 'No messages yet' }}</h2>
                            @if ($canPost && ! $updatesOnly)
                                <p>Send the first message in {{ $section->name }}.</p>
                            @endif
                            @if ($settings->allow_system && EnsureAdmin::allowed(auth()->user()))
                                <p>Send an update from your app.</p>
                                <code>Anslet::alert('{{ $settings->publishing_key }}', 'Hello!');</code>
                            @endif
                        </div>
                    @endif
                </div>
                @if ($live)
                    <button type="button" id="new-messages" hidden>New messages ↓</button>
                @endif
            </div>
            @if ($live && $canPost && ! $updatesOnly)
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
            @elseif (! $thread)
                <p class="topic-closed" id="send-status" role="status">
                    @if (! $live)
                        <a href="{{ $latestUrl }}">Go to the latest messages</a>
                    @elseif ($updatesOnly)
                        Showing system updates only. <a href="{{ $channelUrl }}">Show all messages</a>
                    @elseif (! $profile && $settings->posting === 'readers')
                        Sign in to send messages.
                    @elseif ($settings->allow_replies)
                        You can follow discussions in threads.
                    @else
                        This channel is read-only.
                    @endif
                </p>
            @endif
            @includeWhen($live, 'anslet::sections.conversation-script')
        </section>
        @includeWhen($thread, 'anslet::channel.thread')
    </div>
    @include('anslet::channel.reactions-script')
@endsection
