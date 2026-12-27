@php
    $fixedType = $hasContent || $settings;
    $currentType = $fixedType ? $section->type->value : old('type', $section->type->value);
    $invalidType = $errors->has('type');
@endphp
<label for="type">Section type</label>
<select id="type" name="type" @disabled($fixedType) @required($invalidType)
        aria-invalid="{{ $invalidType ? 'true' : 'false' }}" aria-describedby="{{ $invalidType ? 'type-error' : '' }}">
    @if ($invalidType && ! $fixedType)
        <option value="" selected disabled>Choose a section type</option>
    @endif
    @foreach ($types as $type)
        <option value="{{ $type->value }}" @selected($currentType === $type->value)>{{ $type->label() }}</option>
    @endforeach
</select>
<x-anslet::form-error name="type" />
@if ($hasContent)
    <p class="hint">The type is fixed while this section contains content.</p>
@endif
