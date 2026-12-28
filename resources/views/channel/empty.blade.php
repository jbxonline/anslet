<div class="empty">
    @include('anslet::icon', ['source' => $section])
    <h2>{{ $updatesOnly || ! $hasChat ? 'No updates yet' : 'No messages yet' }}</h2>
    @if ($canPost && ! $updatesOnly)
        <p>Send the first message in {{ $section->name }}.</p>
    @endif
    @if ($settings->allow_system && $isAdmin)
        <p>Send an update from your app.</p>
        <code>Anslet::alert('{{ $settings->publishing_key }}', 'Hello!');</code>
    @endif
</div>
