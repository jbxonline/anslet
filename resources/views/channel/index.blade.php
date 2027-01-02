@use('Anslet\Http\Middleware\EnsureAdmin')
@use('Anslet\Support\Realtime')
@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    @includeWhen($hasChat && $profile && ! $profile->isComplete(), 'anslet::sections.profile-prompt')
    @php
        $channelUrl = route('anslet.sections.show', $section);
        $latestUrl = $updatesOnly ? $channelUrl.'?updates=1' : $channelUrl;
        $timelineParams = array_filter(['cursor' => $page->cursor()?->encode()] + request()->only('updates'));
        $live = ! $thread && $page->onFirstPage();
        $realtime = $profile?->canInteract() && Realtime::options()
            && ($live || ($thread && $settings->allow_replies && $replies->onFirstPage()));
        $typing = $realtime && config('anslet.realtime.typing') && ($thread || (! $updatesOnly && $settings->posting !== 'nobody'));
        $isAdmin = EnsureAdmin::allowed(auth()->user());
    @endphp
    <div class="feed-layout" @if ($realtime) data-live-channel="{{ $section->id }}" data-thread="{{ $thread?->id }}" @endif>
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
                @includeWhen($isAdmin, 'anslet::channel.settings-link')
            </header>
            <div id="{{ $thread ? 'timeline' : 'conversation' }}"
                 @if ($live) data-poll="{{ route('anslet.chat.messages', [$section] + request()->only('updates')) }}" data-context="{{ $context }}" @endif>
                @include('anslet::sections.message-history')
                <div id="{{ $thread ? 'timeline-messages' : 'messages' }}" role="log" tabindex="0" aria-label="Messages">
                    @includeWhen($posts->isNotEmpty(), 'anslet::channel.posts')
                    @includeWhen($posts->isEmpty(), 'anslet::channel.empty')
                </div>
                @if ($live)
                    <button type="button" id="new-messages" hidden>New messages ↓</button>
                @endif
            </div>
            @includeWhen($live && $realtime, 'anslet::channel.live-status')
            @if ($live && $canPost && ! $updatesOnly)
                @include('anslet::sections.composer', [
                    'action' => route('anslet.chat.store', $section), 'recipient' => $section->name, 'mentions' => true,
                ])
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
