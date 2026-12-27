@use('Anslet\Support\MentionText')
@foreach ($messages as $entry)
    @php
        $hiddenFromViewer = $entry->is_hidden && ! $admin;
        $author = $authors->get($entry->user_id);
        $name = $author?->label() ?? 'Member';
    @endphp
    <article class="forum-message" id="message-{{ $entry->id }}" data-message="{{ $entry->id }}">
        @if ($hiddenFromViewer)
            <span class="hidden-message">Message hidden by an admin.</span>
        @else
            @include('anslet::avatar', ['avatar' => $author?->avatar])
            <div>
                <header>
                    <strong>{{ $name }}</strong>
                    @if ($author?->displayName && $author->handle)
                        <span>{{ '@'.$author->handle }}</span>
                    @endif
                    @if ($topic->accepted_message_id === $entry->id)
                        <span class="status published">✓ Accepted answer</span>
                    @endif
                    <time datetime="{{ $entry->created_at->toAtomString() }}">{{ $entry->created_at->format('M j, Y · H:i') }}</time>
                </header>
                @if ($entry->is_hidden)
                    <details class="hidden-message">
                        <summary>Hidden from members</summary>
                        <p dir="auto">{{ $entry->body }}</p>
                    </details>
                @else
                    <p dir="auto">{{ MentionText::highlight($entry->body) }}</p>
                @endif
                <div class="message-actions">
                    @if ($canChooseAnswer && ! $entry->is_hidden && ! $entry->is($topic->openingMessage))
                        <form action="{{ route('anslet.topics.answer', [$section, $topic, $entry]) }}" method="post">
                            @csrf
                            @method('PATCH')
                            <button name="accepted" value="{{ $topic->accepted_message_id === $entry->id ? 0 : 1 }}">
                                {{ $topic->accepted_message_id === $entry->id ? 'Unmark answer' : 'Accept answer' }}
                            </button>
                        </form>
                    @endif
                    @if ($admin)
                        <form action="{{ route('anslet.topics.moderate', [$section, $topic, $entry]) }}" method="post">
                            @csrf
                            @method('PATCH')
                            <button name="action" value="{{ $entry->is_hidden ? 'restore' : 'hide' }}">
                                {{ $entry->is_hidden ? 'Restore message' : 'Hide message' }}
                            </button>
                        </form>
                        @if ($entry->reports_count)
                            <a href="{{ route('anslet.topics.reports', $section) }}">Review reports ({{ $entry->reports_count }})</a>
                        @endif
                    @elseif ($userId !== null && $entry->user_id !== $userId)
                        @if ($entry->reports_count)
                            <span>Reported</span>
                        @else
                            <details class="report-message">
                                <summary>Report</summary>
                                <form method="post" action="{{ route('anslet.topics.report', [$section, $topic, $entry]) }}">
                                    @csrf
                                    <label for="reason-{{ $entry->id }}">Reason for reporting (optional)</label>
                                    <textarea id="reason-{{ $entry->id }}" name="reason" maxlength="500" rows="2"></textarea>
                                    <button class="button secondary">Send report</button>
                                </form>
                            </details>
                        @endif
                    @endif
                </div>
            </div>
        @endif
    </article>
@endforeach
