@use('Anslet\Support\Realtime')
@extends('anslet::layout')

@section('title', $contact->label().' · '.$section->name)

@section('content')
    @php
        $params = [$section, $member, 'thread' => $thread?->id];
        $latestUrl = route('anslet.direct.show', $params);
        $live = $page->onFirstPage();
        $canSend = ! $thread || $settings->allow_replies;
        $realtime = $live && Realtime::options();
        $typing = $realtime && $canSend && config('anslet.realtime.typing');
    @endphp
    <div class="feed-layout" data-direct-layout
         @if ($realtime) data-live-direct="{{ Realtime::direct($section->id, (string) auth()->id(), $member) }}"
         data-member="{{ $member }}" data-thread="{{ $thread?->id }}" @endif>
        @if ($thread)
            @php($closeUrl = route('anslet.direct.show', [$section, $member, 'message' => $thread->id]).'#message-'.$thread->id)
            <section class="panel channel timeline" aria-labelledby="direct-title">
                @include('anslet::direct.header')
                <div id="timeline">
                    @include('anslet::sections.message-history', ['page' => $mainChat['page'], 'latestUrl' => route('anslet.direct.show', [$section, $member])])
                    <div id="timeline-messages" role="log" tabindex="0" aria-label="Messages">
                        @include('anslet::direct.messages', $mainChat)
                    </div>
                </div>
            </section>
            @include('anslet::sections.thread-divider')
        @endif
        <section @class(['panel', 'channel', 'timeline' => !$thread])
                 @if ($thread) id="thread" aria-labelledby="thread-title" tabindex="-1" @else aria-labelledby="direct-title" @endif>
            @if ($thread)
                @include('anslet::sections.thread-header', ['title' => 'Thread with '.$contact->label()])
            @else
                @include('anslet::direct.header')
            @endif
            <div id="conversation" data-direct="{{ $section->id }}"
                 @if ($live) data-poll="{{ route('anslet.direct.messages', $params) }}" data-context="{{ $context }}" @endif>
                @if ($thread)
                    <div class="direct-parent forum-message">
                        @include('anslet::channel.member', ['entry' => $thread])
                    </div>
                @endif
                @include('anslet::sections.message-history')
                <div id="messages" role="log" tabindex="0" aria-label="{{ $thread ? 'Thread replies' : 'Messages' }}">
                    @if ($messages->isEmpty())
                        <div class="empty">
                            @if ($thread)
                                <p>{{ $canSend ? 'Write the first reply in this thread.' : 'No replies yet.' }}</p>
                            @else
                                @include('anslet::avatar', ['name' => $contact->label(), 'avatar' => $contact->avatar])
                                <h2>Start a conversation with {{ $contact->label() }}</h2>
                                <p>Send a message to add this conversation to your menu.</p>
                            @endif
                        </div>
                    @else
                        @include('anslet::direct.messages')
                    @endif
                </div>
                @if ($live)
                    <button type="button" id="new-messages" hidden>New messages ↓</button>
                @endif
            </div>
            @includeWhen($realtime, 'anslet::channel.live-status', ['directMessage' => true])
            @if ($live && $canSend)
                @include('anslet::sections.composer', [
                    'action' => route('anslet.direct.store', $params), 'recipient' => $contact->label(), 'mentions' => false,
                    'placeholder' => $thread ? 'Reply in thread' : 'Message '.$contact->label(),
                ])
            @else
                <p class="topic-closed" id="send-status" role="status">
                    @if (! $live)
                        <a href="{{ $latestUrl }}">Go to the latest messages</a>
                    @else
                        Replies are closed.
                    @endif
                </p>
            @endif
            @includeWhen($live, 'anslet::sections.conversation-script')
        </section>
        @include('anslet::direct.reactions')
    </div>
@endsection
