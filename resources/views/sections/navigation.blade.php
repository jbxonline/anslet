@use('Anslet\Enums\SectionNavigation')
@use('Anslet\Support\HostLayouts')
@php
    $mode = old('navigation', $section?->navigation->value ?? SectionNavigation::Full->value);
    $layouts = HostLayouts::options();
    $layout = old('layout', $section?->layout);
@endphp
<fieldset class="audience-settings section-navigation">
    <legend>Section navigation</legend>
    <div class="menu-platforms">
        <label>
            <span>Show on web<small>When off, only admins see a dimmed menu link.</small></span>
            <input type="hidden" name="show_in_navigation" value="0">
            <input type="checkbox" role="switch" name="show_in_navigation" value="1" @checked(old('show_in_navigation', $section?->show_in_navigation ?? true))
                   @error('show_in_navigation') aria-invalid="true" aria-describedby="show-in-navigation-error" @enderror>
        </label>
        <x-anslet::form-error name="show_in_navigation" />
        <label>
            <span>Show on desktop<small>Show the link in Anslet Desktop even when it’s off on the web.</small></span>
            <input type="hidden" name="show_on_desktop" value="0">
            <input type="checkbox" role="switch" name="show_on_desktop" value="1" @checked(old('show_on_desktop', $section?->show_on_desktop ?? true))
                   @error('show_on_desktop') aria-invalid="true" aria-describedby="show-on-desktop-error" @enderror>
        </label>
        <x-anslet::form-error name="show_on_desktop" />
        <label>
            <span>Show on mobile <small>Coming soon</small></span>
            <input type="checkbox" role="switch" disabled>
        </label>
    </div>
    <p class="hint">Hiding a link doesn’t change who can open the section.</p>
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
            <p class="hint" id="layout-help">A site layout replaces the Anslet header and section menu for web readers. Desktop and management pages keep the Anslet layout.</p>
        </div>
    @endif
    <label for="navigation">{{ $layouts ? 'Menu on standalone Anslet pages' : 'Menu on this section’s pages' }} (web only)</label>
    <select id="navigation" name="navigation" @if (session()->hasOldInput('navigation')) data-selected @endif
            aria-describedby="navigation-help @error('navigation') navigation-error @enderror"
            @error('navigation') aria-invalid="true" @enderror>
        @foreach (SectionNavigation::cases() as $option)
            <option value="{{ $option->value }}" @selected($mode === $option->value)>{{ $option->name }}</option>
        @endforeach
    </select>
    <x-anslet::form-error name="navigation" />
    <p class="hint" id="navigation-help">Full shows icons and names. Collapsed shows icons only. Hidden removes the menu. On desktop, each user can collapse or expand the sidebar.</p>
</fieldset>
