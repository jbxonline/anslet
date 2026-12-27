@use('Anslet\Models\SupportHomeSettings')
@php($heading = old('heading', $settings->heading))
<label for="heading">Welcome heading (optional)</label>
<input type="text" id="heading" name="heading" maxlength="120" placeholder="{{ SupportHomeSettings::DEFAULT_HEADING }}"
       value="{{ is_string($heading) ? $heading : '' }}"
       @error('heading') aria-invalid="true" aria-describedby="heading-error" @enderror>
@error('heading')
    <p id="heading-error" class="error">{{ $message }}</p>
@enderror

<fieldset class="home-shortcuts">
    <legend>Start here</legend>
    <p class="hint">Feature up to three shortcuts. Readers only see items they can open.</p>
    @for ($i = 0; $i < 3; $i++)
        @php($key = old("shortcuts.$i", $settings->shortcuts[$i] ?? null))
        <label for="shortcut-{{ $i }}">Shortcut {{ $i + 1 }}</label>
        <select name="shortcuts[]" id="shortcut-{{ $i }}">
            <option value="">None</option>
            @foreach ($options as $value => $option)
                <option value="{{ $value }}" @selected($key === $value)>
                    {{ $option['section']->name }}{{ str_starts_with($value, 'section:') ? ' (section)' : ' · '.$option['label'] }}
                </option>
            @endforeach
        </select>
        @if (is_string($key) && filled($key) && !isset($options[$key]))
            <p class="hint">This shortcut is unavailable. Choose a replacement or save to remove it.</p>
        @endif
        @error("shortcuts.$i")
            <p class="error">{{ $message }}</p>
        @enderror
    @endfor
    @error('shortcuts')
        <p class="error">{{ $message }}</p>
    @enderror
</fieldset>
