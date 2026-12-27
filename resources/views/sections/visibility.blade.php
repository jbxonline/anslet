@use('Anslet\Enums\SectionType')
@use('Anslet\Enums\SectionVisibility')
<label for="visibility">Who can view this section?</label>
<select name="visibility" id="visibility" aria-describedby="{{ $errors->has('visibility') ? 'visibility-help visibility-error' : 'visibility-help' }}"
        @error('visibility') aria-invalid="true" required data-required-message="Choose who can view this section." @enderror>
    @if ($errors->has('visibility'))
        <option value="" selected disabled>Choose an audience</option>
    @elseif ($section && $section->visibility === null)
        <option disabled @selected($visibility === null)>{{ $section->type === SectionType::SupportHome ? 'Keep inherited access' : 'Keep host access' }}</option>
    @endif
    @foreach (SectionVisibility::cases() as $option)
        <option value="{{ $option->value }}" @selected($visibility === $option->value)>{{ $option->label() }}</option>
    @endforeach
</select>
<x-anslet::form-error name="visibility" />
