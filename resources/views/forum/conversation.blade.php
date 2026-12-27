@use('Illuminate\Support\Str')
<div id="conversation" data-revision="{{ $topic->revision }}" data-url="{{ $topicUrl }}">
    @if ($answer)
        <aside class="accepted-answer" aria-label="Accepted answer">
            <strong>✓ Accepted answer</strong> by {{ $authors->get($answer->user_id)?->label() ?? 'Member' }}
            <p dir="auto">{{ Str::limit($markdown->plainText($answer->body), 280) }}</p>
            <a href="{{ $messages->contains($answer) ? '' : $topicUrl.'?message='.$answer->id }}#message-{{ $answer->id }}">View answer</a>
        </aside>
    @endif
    @include('anslet::sections.message-history', ['latestUrl' => $topicUrl])
    <div id="messages" role="log" tabindex="0" aria-label="Messages">
        @include('anslet::forum.messages')
    </div>
</div>
