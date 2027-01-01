@use('Anslet\Enums\SectionType')
@use('Anslet\Models\ChannelSettings')
@php
    $channel = $section?->type === SectionType::Channel ? $section->channelSettings : null;
    $posting = old('channel.posting', $channel?->posting ?? 'readers');
    $posters = session()->hasOldInput('channel') ? (array) old('channel.posting_roles', []) : ($channel?->posting_roles ?? []);
    $key = old('channel.publishing_key', $channel?->publishing_key);
    $postingError = $errors->first('channel.posting_roles') ?: $errors->first('channel.posting_roles.*');
@endphp
<fieldset class="audience-settings channel-settings">
    <legend>Channel settings</legend>
    @if (! $channel)
        <div id="channel-presets" hidden>
            <span>Start with a preset</span>
            <div>
                <button type="button" data-posting="readers">Chat</button>
                <button type="button" data-posting="admins" data-system data-reactions>Announcements</button>
                <button type="button" data-posting="nobody" data-system>System feed</button>
                <button type="button" data-posting="readers" data-system data-reactions data-replies>Mixed</button>
            </div>
            <p class="hint">Presets change the settings below. Your viewing audience stays the same.</p>
        </div>
    @endif
    <label for="channel-posting">Who can post new messages?</label>
    <select name="channel[posting]" id="channel-posting" aria-describedby="{{ $errors->has('channel.posting') ? 'posting-help channel-posting-error' : 'posting-help' }}"
            @error('channel.posting') aria-invalid="true" @enderror>
        @foreach (ChannelSettings::POSTING as $value => $label)
            <option value="{{ $value }}" @selected($posting === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <x-anslet::form-error name="channel.posting" />
    <p id="posting-help" class="hint">People need viewing access to post. Choose Nobody for a read-only channel or app updates only.</p>
    <fieldset class="audience-roles posting-roles" data-field-group
              @if ($postingError) aria-invalid="true" aria-describedby="channel-posting-roles-error" @endif>
        <legend>Posting roles</legend>
        @include('anslet::sections.role-options', [
            'field' => 'channel[posting_roles][]', 'selected' => $posters, 'emptyMessage' => 'Create a role or choose another posting option.',
        ])
    </fieldset>
    <x-anslet::form-error name="channel.posting_roles" :message="$postingError" />
    @foreach (['allow_system' => 'Accept system messages', 'allow_replies' => 'Allow threaded replies', 'allow_reactions' => 'Allow reactions'] as $option => $label)
        <input type="hidden" name="channel[{{ $option }}]" value="0">
        <label class="section-active">
            <input type="checkbox" name="channel[{{ $option }}]" value="1" @checked(old("channel.$option", $channel?->$option))
                   @error("channel.$option") aria-invalid="true" aria-describedby="channel-{{ str_replace('_', '-', $option) }}-error" @enderror>
            {{ $label }}
        </label>
        <x-anslet::form-error :name="'channel.'.$option" />
        @if ($option === 'allow_system')
            <p class="hint">
                @if ($channel)
                    <a href="{{ route('anslet.webhooks.index', $section) }}">Incoming webhooks</a> let other apps post Slack notifications here.
                    {{ $channel->allow_system ? 'Turning this off pauses all webhooks.' : 'Save with system messages enabled before creating a webhook.' }}
                @else
                    Enable system messages to use incoming webhooks. You can add them after saving the channel.
                @endif
            </p>
            <div class="publishing-key">
                <label for="publishing-key">Publishing key</label>
                <input type="text" id="publishing-key" name="channel[publishing_key]" maxlength="255"
                       value="{{ is_string($key) ? $key : '' }}" placeholder="product-updates" autocapitalize="none" spellcheck="false"
                       aria-describedby="{{ $errors->has('channel.publishing_key') ? 'key-help channel-publishing-key-error' : 'key-help' }}"
                       @error('channel.publishing_key') aria-invalid="true" @enderror>
                <x-anslet::form-error name="channel.publishing_key" />
                <p class="hint" id="key-help">Use lowercase letters and single hyphens. Your app sends updates to this key with <code>Anslet::alert()</code>. Renaming the channel keeps the key.</p>
                @if ($channel?->publishing_key)
                    <p class="hint">If you change this key, update your app’s calls too.</p>
                @endif
            </div>
        @endif
    @endforeach
    <p class="hint">Signed-in readers can reply or react when enabled, even if they can’t start a message. Turning these off keeps past activity visible.</p>
    <x-anslet::form-error name="channel" />
</fieldset>
@if (! $channel)
    <script>
        (() => {
            const presets = document.getElementById('channel-presets');
            const fields = presets.closest('fieldset');
            /** @type {HTMLInputElement} */
            const key = document.getElementById('publishing-key');
            /** @type {HTMLInputElement} */
            const nameInput = document.getElementById('name');
            const system = fields.querySelector('[name="channel[allow_system]"][type=checkbox]');
            function suggestKey() {
                if (!system.checked || (key.value && !key.dataset.suggested)) return;
                key.value = nameInput.value.toLowerCase().replace(/[^a-z]+/g, '-').replace(/^-|-$/g, '');
                key.dataset.suggested = 'true';
            }
            key.addEventListener('input', () => delete key.dataset.suggested);
            system.addEventListener('change', suggestKey);
            nameInput.addEventListener('input', suggestKey);
            presets.hidden = false;
            presets.addEventListener('click', event => {
                const button = event.target.closest('button');
                if (!(button instanceof HTMLButtonElement)) return;
                const preset = button.dataset;
                document.getElementById('channel-posting').value = preset.posting;
                for (const option of ['system', 'reactions', 'replies']) {
                    fields.querySelector('[name="channel[allow_' + option + ']"][type=checkbox]').checked = option in preset;
                }
                suggestKey();
                for (const item of presets.querySelectorAll('button')) item.setAttribute('aria-pressed', String(item === button));
            });
            fields.addEventListener('change', event => {
                if (event.target === key) return;
                for (const item of presets.querySelectorAll('button')) item.setAttribute('aria-pressed', 'false');
            });
        })();
    </script>
@endif
