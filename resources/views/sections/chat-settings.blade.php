@use('Anslet\Enums\SectionType')
@php($existingChat = $section?->type === SectionType::Chat)
<fieldset class="audience-settings chat-settings">
    <legend>Chat settings</legend>
    @include('anslet::sections.audience', ['key' => 'chat', 'audience' => $existingChat ? $section->chatSettings : null, 'legacy' => $existingChat])
    <p class="hint">Everyone with access can read the channel’s history and send messages.</p>
    @if ($errors->has('chat') || $errors->has('chat.*'))
        <p class="error" role="alert">{{ $errors->first('chat') ?: $errors->first('chat.*') }}</p>
    @endif
</fieldset>
