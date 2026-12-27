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
                @include('anslet::forum.audience')
            </div>
            @if ($canStart)
                <a class="button" href="{{ route('anslet.topics.create', $section) }}">+ New topic</a>
            @else
                <p class="hint">Only admins can start topics.</p>
            @endif
        </div>
        @unless ($profile->isComplete())
            @include('anslet::sections.profile-prompt')
        @endunless
        @php
            $search = $query === '' ? [] : ['query' => $query];
            $filter = $archived ? ['archived' => 1] : ($following ? ['following' => 1] : []);
        @endphp
        <section class="panel" aria-label="Forum topics">
            <div class="forum-toolbar">
                <nav class="forum-tabs" aria-label="Topic lists">
                    <a href="{{ route('anslet.sections.show', [$section] + $search) }}" @unless ($archived || $following) aria-current="page" @endunless><span>Active<span class="tab-label"> topics</span></span></a>
                    <a href="{{ route('anslet.sections.show', [$section, 'following' => 1] + $search) }}" @if ($following) aria-current="page" @endif>Following</a>
                    <a href="{{ route('anslet.sections.show', [$section, 'archived' => 1] + $search) }}" @if ($archived) aria-current="page" @endif>Archived</a>
                    @if ($admin)
                        <a href="{{ route('anslet.topics.reports', $section) }}">Reports @if ($reportCount)<span class="count">{{ $reportCount }}</span>@endif</a>
                    @endif
                </nav>
                <form role="search" class="forum-search" action="{{ route('anslet.sections.show', $section) }}">
                    @foreach ($filter as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <input type="search" name="query" aria-label="Search topics and messages" placeholder="Search discussions" maxlength="200" value="{{ $query }}">
                    <button aria-label="Search">
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
                        </svg>
                    </button>
                </form>
            </div>
            @error('query')
                <p class="error panel-head">{{ $message }}</p>
            @enderror
            @if ($query !== '')
                <p class="search-summary">Results for “{{ $query }}” <a href="{{ route('anslet.sections.show', [$section] + $filter) }}">Clear search</a></p>
            @endif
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
                            @if ($topic->unread_count)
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
                            @if ($topic->is_subscribed && ! $following)
                                <span class="status">Following</span>
                            @endif
                        </div>
                        @if ($match)
                            <p class="topic-excerpt">{{ Str::excerpt($match->body, $query, ['radius' => 64]) ?? Str::limit($match->body, 128) }}</p>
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
