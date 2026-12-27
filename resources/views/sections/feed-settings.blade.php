@use('Anslet\Enums\SectionType')
@php
    $feed = $section?->type === SectionType::SystemFeed ? $section->feedSettings : null;
    $channel = old('feed.channel', $feed?->channel);
    $allowReactions = old('feed.allow_reactions', $feed?->allow_reactions);
    $allowReplies = old('feed.allow_replies', $feed?->allow_replies);
@endphp
<fieldset class="audience-settings feed-settings">
    <legend>System feed settings</legend>
    <label for="feed-channel">Channel name</label>
    <input id="feed-channel" type="text" name="feed[channel]" maxlength="255" value="{{ is_string($channel) ? $channel : '' }}"
           placeholder="product-updates" autocapitalize="none" spellcheck="false"
           aria-describedby="{{ $errors->has('feed.channel') ? 'channel-hint feed-channel-error' : 'channel-hint' }}"
           aria-invalid="{{ $errors->has('feed.channel') ? 'true' : 'false' }}">
    <x-anslet::form-error name="feed.channel" />
    <p class="hint" id="channel-hint">Use lowercase letters and single hyphens. Your app sends alerts to this name.</p>
    @if ($feed)
        <p class="hint">If you rename this channel, update your app’s calls to <code>Anslet::alert()</code>.</p>
    @endif

    <input type="hidden" name="feed[allow_reactions]" value="0">
    <label class="section-active">
        <input type="checkbox" name="feed[allow_reactions]" value="1" @checked($allowReactions)
               @if ($errors->has('feed.allow_reactions')) aria-invalid="true" aria-describedby="feed-allow-reactions-error" @endif>
        Allow reactions
    </label>
    <x-anslet::form-error name="feed.allow_reactions" />
    <input type="hidden" name="feed[allow_replies]" value="0">
    <label class="section-active">
        <input type="checkbox" name="feed[allow_replies]" value="1" @checked($allowReplies)
               @if ($errors->has('feed.allow_replies')) aria-invalid="true" aria-describedby="feed-allow-replies-error" @endif>
        Allow replies
    </label>
    <x-anslet::form-error name="feed.allow_replies" />
    <p class="hint">Replies stay in a thread under each update. Turning either option off keeps past activity visible.</p>
    <x-anslet::form-error name="feed" />
</fieldset>
