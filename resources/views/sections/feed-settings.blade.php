@use('Anslet\Enums\SectionType')
@php
    $feed = $section?->type === SectionType::SystemFeed ? $section->feedSettings : null;
    $channel = old('feed.channel', $feed?->channel);
@endphp
<fieldset class="audience-settings feed-settings">
    <legend>System feed settings</legend>
    <label for="feed-channel">Channel name</label>
    <input id="feed-channel" type="text" name="feed[channel]" maxlength="255" value="{{ is_string($channel) ? $channel : '' }}"
           placeholder="product-updates" autocapitalize="none" spellcheck="false" aria-describedby="channel-hint"
           @error('feed.channel') aria-invalid="true" @enderror>
    <p class="hint" id="channel-hint">Use lowercase letters and single hyphens. Your app sends alerts to this name.</p>
    @if ($feed)
        <p class="hint">If you rename this channel, update your app’s calls to <code>Anslet::alert()</code>.</p>
    @endif

    @include('anslet::sections.audience', ['key' => 'feed', 'audience' => $feed])
    <input type="hidden" name="feed[allow_reactions]" value="0">
    <label class="section-active">
        <input type="checkbox" name="feed[allow_reactions]" value="1" @checked(old('feed.allow_reactions', $feed?->allow_reactions))>
        Allow reactions
    </label>
    <input type="hidden" name="feed[allow_replies]" value="0">
    <label class="section-active">
        <input type="checkbox" name="feed[allow_replies]" value="1" @checked(old('feed.allow_replies', $feed?->allow_replies))>
        Allow replies
    </label>
    <p class="hint">Replies stay in a thread under each update. Turning either option off keeps past activity visible.</p>
    @if ($errors->has('feed') || $errors->has('feed.*'))
        <p class="error" role="alert">{{ $errors->first('feed') ?: $errors->first('feed.*') }}</p>
    @endif
</fieldset>
