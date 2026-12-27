<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\ProfileRecord;
use Anslet\Models\Section;
use Anslet\Support\Profile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileController
{
    public function edit(Request $request): View
    {
        abort_unless(Profile::usesAnslet(), 404);

        return view('anslet::profile', [
            'profile' => Profile::forUser($request->user()),
            'sectionId' => $request->integer('section'),
        ]);
    }

    /** @throws Throwable */
    public function update(Request $request): RedirectResponse
    {
        abort_unless(Profile::usesAnslet(), 404);

        $id = (string) $request->user()->getAuthIdentifier();
        $presence = config('anslet.profile.required') ? 'required' : 'nullable';
        $handle = $request->input('handle');
        if (is_string($handle)) {
            $handle = strtolower(Str::chopStart(trim($handle), '@'));
            $request->merge(['handle' => $handle === '' ? null : $handle]);
        }

        $validated = $request->validate([
            'display_name' => [$presence, 'string', 'max:100'],
            'handle' => [
                'bail', $presence, 'string', 'max:30', 'regex:/^[a-z0-9_]+$/D',
                Rule::unique(ProfileRecord::class)->ignore($id, 'user_id'),
            ],
            'avatar' => [
                'bail', 'nullable', 'prohibited_if_accepted:remove_avatar', 'image',
                'mimes:jpg,jpeg,png,webp,gif', 'max:2048', 'dimensions:max_width=4096,max_height=4096',
            ],
            'remove_avatar' => ['boolean'],
        ], [
            'handle.regex' => 'Use only letters, numbers and underscores in your handle.',
            'avatar.prohibited_if_accepted' => 'Choose a new avatar or remove the current one.',
        ]);

        $record = ProfileRecord::query()->firstOrNew(['user_id' => $id]);
        $record->display_name = $validated['display_name'] ?? null;
        $record->handle = $validated['handle'] ?? null;

        try {
            $record->saveWithAvatar($request->file('avatar'), $request->boolean('remove_avatar'));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => 'This handle is already taken.']);
        }

        // Only return to a package section. Never redirect to a submitted URL.
        if ($sectionId = $request->integer('section')) {
            $section = Section::query()->find($sectionId);
            if ($section && ($section->type->isInteractive() || $section->type === SectionType::SystemFeed) && EnsureCanViewSection::allowed($section)) {
                return to_route('anslet.sections.show', $section);
            }
        }

        return to_route('anslet.profile.edit')->with('anslet.profile.saved', true);
    }

    public function avatar(Request $request): StreamedResponse
    {
        abort_unless(Profile::usesAnslet(), 404);

        $path = ProfileRecord::query()->find((string) $request->user()->getAuthIdentifier())?->avatar_path;
        $disk = Storage::disk(config('anslet.profile.avatar_disk'));
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
