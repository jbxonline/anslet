@use('Anslet\Enums\SectionNavigation')
@use('Anslet\Support\HostLayouts')
@php
    $mode = old('navigation', $section?->navigation->value ?? SectionNavigation::Full->value);
    $layouts = HostLayouts::options();
    $layout = old('layout', $section?->layout);
@endphp
<fieldset class="audience-settings section-navigation">
    <legend>Section navigation</legend>
    <input type="hidden" name="show_in_navigation" value="0">
    <label class="section-active">
        <input type="checkbox" name="show_in_navigation" value="1" @checked(old('show_in_navigation', $section?->show_in_navigation ?? true))
               aria-describedby="show-in-navigation-help @error('show_in_navigation') show-in-navigation-error @enderror"
               @error('show_in_navigation') aria-invalid="true" @enderror>
        Show this section in the menu
    </label>
    <x-anslet::form-error name="show_in_navigation" />
    <p class="hint" id="show-in-navigation-help">When unchecked, only admins see a dimmed link. Anyone with access can still open the URL.</p>
    @if ($layouts && (!$section || $section->type->supportsHostLayout() || (!$hasContent && !$settings)))
        <div class="section-layout">
            <label for="layout">Page layout</label>
            <select id="layout" name="layout" aria-describedby="layout-help @error('layout') layout-error @enderror"
                    @error('layout') aria-invalid="true" @enderror>
                <option value="">Anslet (default)</option>
                @foreach ($layouts as $key => $label)
                    <option value="{{ $key }}" @selected($layout === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <x-anslet::form-error name="layout" />
            <p class="hint" id="layout-help">A site layout replaces the Anslet header and section menu for readers. Management pages keep the Anslet layout.</p>
        </div>
    @endif
    <label for="navigation">{{ $layouts ? 'Menu on standalone Anslet pages' : 'Menu on this section’s pages' }}</label>
    <select id="navigation" name="navigation" @if (session()->hasOldInput('navigation')) data-selected @endif
            aria-describedby="navigation-help @error('navigation') navigation-error @enderror"
            @error('navigation') aria-invalid="true" @enderror>
        @foreach (SectionNavigation::cases() as $option)
            <option value="{{ $option->value }}" @selected($mode === $option->value)>{{ $option->name }}</option>
        @endforeach
    </select>
    <x-anslet::form-error name="navigation" />
    <p class="hint" id="navigation-help">Full shows icons and names. Collapsed shows icons only. Hidden removes the menu.</p>
</fieldset>
