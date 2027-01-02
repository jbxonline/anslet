@use('Anslet\Enums\SectionType')
@use('Anslet\Models\DirectMessageSettings')
@php
    $direct = $section?->type === SectionType::DirectMessages ? $section->directMessageSettings : null;
    $days = old('direct_messages.recent_days', $direct?->recent_days ?? DirectMessageSettings::DEFAULT_DAYS);
@endphp
<fieldset class="audience-settings direct-message-settings">
    <legend>Direct Messages</legend>
    <label for="recent-days">Days to keep people in the menu</label>
    <input id="recent-days" type="number" name="direct_messages[recent_days]" min="1" max="3650" step="1"
           value="{{ is_numeric($days) ? $days : '' }}" aria-describedby="recent-days-help @error('direct_messages.recent_days') direct-messages-recent-days-error @enderror"
           @error('direct_messages.recent_days') aria-invalid="true" @enderror>
    <x-anslet::form-error name="direct_messages.recent_days" />
    <p class="hint" id="recent-days-help">A message from either person restarts the timer. After that, search for the person to reopen the conversation. Messages stay in the history.</p>
    @foreach (['allow_reactions' => 'Allow emoji reactions', 'allow_replies' => 'Allow replies in threads'] as $key => $label)
        <input type="hidden" name="direct_messages[{{ $key }}]" value="0">
        <label class="section-active">
            <input type="checkbox" name="direct_messages[{{ $key }}]" value="1" @checked(old('direct_messages.'.$key, $direct?->$key ?? true))>
            {{ $label }}
        </label>
        <x-anslet::form-error :name="'direct_messages.'.$key" />
    @endforeach
    <p class="hint">Turning either option off keeps existing reactions and threads visible.</p>
</fieldset>
<script>
    (() => {
        const days = document.getElementById('recent-days');
        const visibility = document.getElementById('visibility');
        const publicOption = visibility.querySelector('[value="public"]');
        function update() {
            const direct = document.querySelector('[name="type"]:checked, #type option:checked')?.value === 'direct_messages';
            publicOption.disabled = publicOption.hidden = direct;
            if (direct && visibility.value === 'public') visibility.value = 'hidden';
            days.required = direct;
            days.disabled = !direct;
        }
        document.querySelectorAll('[name="type"]').forEach(field => field.addEventListener('change', update));
        update();
    })();
</script>
