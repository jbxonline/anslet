<?php

namespace Anslet\Http\Controllers;

use Anslet\Models\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BrandingController
{
    public function edit(): View
    {
        return view('anslet::branding', ['branding' => Branding::current()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $color = ['required', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'];
        $validated = $request->validate([
            'app_title' => ['required', 'string', 'max:100'],
            'primary_light' => $color,
            'primary_dark' => $color,
            'accent_light' => $color,
            'accent_dark' => $color,
            'logo' => [
                'bail', 'nullable', 'prohibited_if_accepted:remove_logo', 'file', 'max:2048',
                'mimetypes:image/jpeg,image/png,image/webp', 'dimensions:max_width=4096,max_height=4096',
            ],
            'remove_logo' => ['boolean'],
        ], [
            'app_title.required' => 'Enter the app title.',
            'logo.prohibited_if_accepted' => 'Choose a new logo or remove the current one.',
            'logo.mimetypes' => 'Choose a JPG, PNG or WebP image for the logo.',
            'logo.dimensions' => 'Choose a valid logo no larger than 4096 × 4096 pixels.',
            'logo.max' => 'Choose a logo no larger than 2 MB.',
            '*.regex' => 'Choose a colour with a six-digit hex code.',
        ]);

        $changes = Arr::except($validated, ['logo', 'remove_logo']);
        if ($logo = $validated['logo'] ?? null) {
            $changes['logo_id'] = (string) Str::uuid();
            $changes['logo_type'] = $logo->getMimeType();
            $changes['logo_data'] = base64_encode($logo->get());
        } elseif ($request->boolean('remove_logo')) {
            $changes += ['logo_id' => null, 'logo_type' => null, 'logo_data' => null];
        }
        Branding::query()->whereKey(1)->update($changes);

        return to_route('anslet.branding.edit')->with('anslet.branding.saved', true);
    }

    public function logo(string $logo): Response
    {
        $branding = Branding::query()->where('logo_id', $logo)->firstOrFail(['logo_type', 'logo_data']);

        return response(base64_decode($branding->logo_data), 200, [
            'Content-Type' => $branding->logo_type,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
