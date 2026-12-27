@use('Illuminate\Support\Str')
@extends('anslet::layout')

@section('title', $section->name)

@section('content')
    <div class="forum-list">
        <div class="title section-title">
            <div>
                <h1>
                    @include('anslet::icon', ['type' => $section->type])
                    {{ $section->name }}
                </h1>
                <p class="forum-audience">@include('anslet::sections.audience-label', ['kind' => 'forum'])</p>
            </div>
            @if ($canStart)
                <a class="button" href="{{ route('anslet.topics.create', $section) }}">+ New topic</a>
            @elseif ($profile)
                <p class="hint">Only admins can start topics.</p>
            @endif
        </div>
        @includeWhen($profile && ! $profile->isComplete(), 'anslet::sections.profile-prompt')
        @php
            $search = $query === '' ? [] : ['query' => $query];
            $filter = $archived ? ['archived' => 1] : ($following ? ['following' => 1] : []);
        @endphp
        <section class="panel" aria-label="Forum topics">
            @include('anslet::forum.toolbar')
            @forelse ($topics as $topic)
                @php
                    $author = $authors->get($topic->openingMessage->user_id);
                    $name = $author?->label() ?? 'Member';
                    $replies = $topic->visible_messages_count - (int) ! $topic->openingMessage->is_hidden;
                    $lastPost = $topic->visible_messages_max_created_at ?? $topic->created_at;
                    $match = $matches->get($topic->match_id);
                    $link = route('anslet.topics.show', [$section, $topic]);
                @endphp
                <a class="topic-row" href="{{ $match ? $link.'?message='.$match->id.'#message-'.$match->id : $link }}">
                    @if ($topic->openingMessage->is_hidden)
                        @include('anslet::icon', ['type' => $section->type])
                    @else
                        @include('anslet::avatar', ['avatar' => $author?->avatar])
                    @endif
                    <div>
                        <h2>
                            @if ($topic->is_pinned && ! $topic->is_archived)
                                <svg class="pin" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" role="img" aria-label="Pinned">
                                    <title>Pinned</title><path d="m14 2 8 8-2 1-1-1-5 6v4l-4-4-7 6-1-1 6-7-4-4h4l6-5-1-1z"/>
                                </svg>
                            @endif
                            {{ $topic->title }}
                        </h2>
                        <div class="topic-meta">
                            <span>{{ $topic->openingMessage->is_hidden ? 'Opening message hidden' : 'Started by '.$name }}</span>
                            @if ($profile && $topic->unread_count)
                                <span class="status unread">{{ $topic->unread_count }} unread</span>
                            @endif
                            @if ($topic->accepted_message_id)
                                <span class="status published">Solved</span>
                            @endif
                            @if ($topic->is_archived)
                                <span class="status">Archived</span>
                            @elseif ($topic->is_read_only)
                                <span class="status">Read-only</span>
                            @endif
                            @if ($profile && $topic->is_subscribed && ! $following)
                                <span class="status">Following</span>
                            @endif
                        </div>
                        @if ($match)
                            @php($excerpt = $markdown->plainText($match->body))
                            <p class="topic-excerpt">{{ Str::excerpt($excerpt, $query, ['radius' => 64]) ?? Str::limit($excerpt, 128) }}</p>
                        @endif
                    </div>
                    <span class="topic-replies">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                            <path d="M6 4h12a3 3 0 0 1 3 3v7a3 3 0 0 1-3 3h-7l-6 4v-4a3 3 0 0 1-2-3V7a3 3 0 0 1 3-3Z"/>
                        </svg>
                        {{ $replies }} {{ $replies === 1 ? 'reply' : 'replies' }}
                    </span>
                    <time datetime="{{ $lastPost->toAtomString() }}" title="{{ $lastPost->toDayDateTimeString() }}">
                        {{ $lastPost->isAfter(now()->subMinute()) ? 'Just now' : $lastPost->diffForHumans() }}
                    </time>
                </a>
            @empty
                <div class="empty">
                    @include('anslet::empty')
                    <h2>{{ match (true) {
                        $query !== '' => 'No matching topics',
                        $following => 'No followed topics yet',
                        $archived => 'No archived topics',
                        default => 'No topics yet',
                    } }}</h2>
                    @if ($query !== '')
                        <p>Try a different phrase or switch topic lists.</p>
                    @elseif ($following)
                        <p>Choose Follow in a topic to see it here and get unread badges in the sections menu.</p>
                    @elseif (! $archived && $canStart)
                        <p>Start the first conversation in {{ $section->name }}.</p>
                    @endif
                </div>
            @endforelse
            @if ($topics->hasPages())
                <nav class="library-pages" aria-label="Topic pages">
                    @if ($topics->previousPageUrl())
                        <a href="{{ $topics->previousPageUrl() }}">Previous</a>
                    @endif
                    <span>Page {{ $topics->currentPage() }}</span>
                    @if ($topics->nextPageUrl())
                        <a href="{{ $topics->nextPageUrl() }}">Next</a>
                    @endif
                </nav>
            @endif
        </section>
    </div>
@endsection
