@use('Anslet\Enums\SectionNavigation')
@use('Anslet\Enums\SectionType')
<fieldset data-field-group data-required-message="Choose a section type." @error('type') aria-invalid="true" aria-describedby="type-error" @enderror>
    <legend><h2>Add section</h2></legend>
    @foreach ($types as $type)
        @if ($type === SectionType::SupportHome && $home)
            <a class="choice home-settings" href="{{ route('anslet.sections.edit', $home) }}">
                @include('anslet::icon', ['source' => $home])
                Support Home settings
            </a>
            @continue
        @endif
        <label class="choice">
            @include('anslet::icon', ['source' => $type])
            <span>{{ $type->label() }}
                @if ($type === SectionType::SupportHome)
                    <small>Always first · One per installation</small>
                @endif
            </span>
            <input type="radio" name="type" form="section-details" aria-controls="section-details"
                   data-label="{{ $type->label() }}" data-menu-default="{{ SectionNavigation::forType($type)->value }}"
                   required value="{{ $type->value }}" @checked(old('type', request('add') === 'channel' ? 'channel' : null) === $type->value)>
        </label>
    @endforeach
</fieldset>
<x-anslet::form-error name="type" />
