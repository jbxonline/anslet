@use('Anslet\Enums\SectionType')
@use('Anslet\Enums\SectionVisibility')
<label for="visibility">Who can view this section?</label>
<select name="visibility" id="visibility" aria-describedby="visibility-help" @error('visibility') aria-invalid="true" @enderror>
    @if ($section && $section->visibility === null)
        <option disabled @selected($visibility === null)>{{ $section->type === SectionType::SupportHome ? 'Keep inherited access' : 'Keep host access' }}</option>
    @endif
    @foreach (SectionVisibility::cases() as $option)
        <option value="{{ $option->value }}" @selected($visibility === $option->value)>{{ $option->label() }}</option>
    @endforeach
</select>
