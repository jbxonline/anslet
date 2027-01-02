<?php

namespace Anslet\Http\Controllers;

use Anslet\Models\UserSettings;
use Anslet\Support\Profile;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PersonalSettingsController
{
    public function edit(Request $request): View
    {
        return view('anslet::personal-settings', [
            'profile' => Profile::forUser($request->user()),
            'sectionId' => $request->integer('section'),
            'userTheme' => UserSettings::themeFor($request->user()),
        ]);
    }

    public function update(Request $request): Response
    {
        $validated = $request->validate([
            'theme' => ['required', 'string', Rule::in(UserSettings::THEMES)],
        ], ['theme.*' => 'Choose one of the available themes.']);

        UserSettings::query()->updateOrCreate(
            ['user_id' => (string) $request->user()->getAuthIdentifier()],
            $validated,
        );

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return to_route('anslet.personal.edit', ['section' => $request->integer('section') ?: null])
            ->with('anslet.theme.saved', true);
    }
}
