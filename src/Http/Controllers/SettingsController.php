<?php

namespace Anslet\Http\Controllers;

use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Http\RootRedirect;
use Anslet\Models\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController
{
    public function edit(): View
    {
        $sections = EnsureCanViewSection::visibleSections();

        return view('anslet::settings', [
            'root' => RootRedirect::path(),
            'settings' => Settings::current(),
            'sections' => $sections,
            'duplicates' => $sections->pluck('name')->duplicates(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_if(RootRedirect::path() === null, 404);

        $validated = $request->validate([
            'root_redirect_enabled' => ['required', 'boolean'],
            'root_redirect_section_id' => [
                'bail', 'nullable', 'integer', Rule::in(EnsureCanViewSection::visibleSections()->modelKeys()),
            ],
        ], [
            'root_redirect_enabled.*' => 'Choose whether to redirect visitors.',
            'root_redirect_section_id.*' => 'Choose an available section or the first section in the list.',
        ]);

        Settings::current()->update($validated);

        return to_route('anslet.settings.edit')->with('anslet.settings.saved', true);
    }
}
