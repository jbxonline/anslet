@use('Anslet\Models\ForumMessage')
@extends('anslet::layout')

@section('title', $topic->title)

@section('content')
    @php($topicUrl = route('anslet.topics.show', [$section, $topic]))
    <div class="topic">
        <nav class="breadcrumbs" aria-label="Breadcrumb">
            <a href="{{ route('anslet.sections.show', $section) }}">{{ $section->name }}</a>
            @if ($topic->is_archived)
                <span aria-hidden="true">/</span>
                <a href="{{ route('anslet.sections.show', [$section, 'archived' => 1]) }}">Archived</a>
            @endif
        </nav>
        <div class="title">
            <div>
                <h1>{{ $topic->title }}</h1>
                <p class="forum-audience">@include('anslet::sections.audience-label', ['kind' => 'forum'])</p>
            </div>
            @if ($userId !== null)
                <div class="topic-controls">
                    <form method="post" action="{{ route('anslet.topics.subscription', [$section, $topic]) }}">
                        @csrf
                        @method('PUT')
                        <button class="button {{ $subscribed ? 'secondary' : '' }}" name="is_subscribed" value="{{ $subscribed ? 0 : 1 }}"
                                title="{{ $subscribed ? 'Stop following this topic' : 'Show new replies in the sections menu' }}">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M5 10a7 7 0 0 1 14 0c0 5 2 5 2 7H3c0-2 2-2 2-7Zm5 10a2.4 2.4 0 0 0 4 0"/>
                            </svg>
                            {{ $subscribed ? 'Unfollow' : 'Follow' }}
                        </button>
                    </form>
                    @if ($admin)
                        <details class="topic-settings">
                            <summary class="button secondary">
                                Manage topic
                                <svg width="14" height="14" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                    <path d="m2 5 5 5 5-5"/>
                                </svg>
                            </summary>
                            <form class="panel" action="{{ route('anslet.topics.update', [$section, $topic]) }}" method="post">
                                @csrf
                                @method('PATCH')
                                @if ($topic->is_archived)
                                    <button name="is_archived" value="0">Restore topic</button>
                                @else
                                    <button name="is_pinned" value="{{ $topic->is_pinned ? 0 : 1 }}">
                                        {{ $topic->is_pinned ? 'Unpin topic' : 'Pin topic' }}
                                    </button>
                                    <button name="is_read_only" value="{{ $topic->is_read_only ? 0 : 1 }}">
                                        {{ $topic->is_read_only ? 'Allow replies' : 'Make read-only' }}
                                    </button>
                                    <button name="is_archived" value="1">Archive topic</button>
                                @endif
                            </form>
                        </details>
                    @endif
                </div>
            @endif
        </div>
        @if (session()->has('anslet.forum'))
            <p class="notice" role="status">{{ session('anslet.forum') }}</p>
        @endif
        @error('reason')
            <p class="error" role="alert">{{ $message }}</p>
        @enderror
        <section class="panel" aria-label="Discussion">
            @include('anslet::forum.conversation')
            @if (! $topic->acceptsReplies())
                <p class="topic-closed">{{ $topic->is_archived ? 'This topic is archived.' : 'This topic is read-only.' }} Replies are closed.</p>
            @elseif ($userId === null)
                <p class="topic-closed">Sign in to reply or follow this topic.</p>
            @elseif (! $page->onFirstPage())
                <p class="topic-closed"><a href="{{ $topicUrl }}#reply">Go to the latest messages to reply</a></p>
            @else
                @php($body = old('message'))
                <form id="reply" method="post" action="{{ route('anslet.topics.reply', [$section, $topic]) }}">
                    @csrf
                    <input type="hidden" name="context" value="{{ $context }}">
                    <label for="message">Reply</label>
                    <textarea name="message" id="message" rows="2" maxlength="{{ ForumMessage::MAX_LENGTH }}" required
                              aria-describedby="send-status" placeholder="Write a message… Type @ to mention someone">{{ is_string($body) ? $body : '' }}</textarea>
                    <button type="submit">Send</button>
                    <p id="send-status" class="error" role="status">{{ $errors->first('message') }}</p>
                </form>
                @include('anslet::sections.mention-picker')
            @endif
        </section>
        @if ($page->onFirstPage())
            @include('anslet::sections.conversation-script')
        @endif
    </div>
@endsection
