<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Models\Branding;
use Anslet\Models\DesktopDevice;
use Anslet\Models\Section;
use Anslet\Support\DesktopAlerts;
use Anslet\Support\MentionDirectory;
use Anslet\Support\MentionInbox;
use Anslet\Support\Profile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class MentionController
{
    public function suggestions(Request $request, Section $section): JsonResponse
    {
        abort_unless(in_array($section->type, [SectionType::Forum, SectionType::Channel], true), 404);
        abort_unless(Profile::forUser($request->user())->canInteract(), 403);
        abort_if($section->type === SectionType::Channel && ! $section->channelSettings->canPost($request->user()), 403);
        $input = $request->validate(['query' => ['nullable', 'string', 'max:100']]);

        return response()->json(MentionDirectory::suggestions($section, $input['query'] ?? ''))
            ->header('Cache-Control', 'private, no-store');
    }

    /** @throws Throwable */
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate(['page' => ['integer', 'min:1']]);
        $inbox = new MentionInbox(Profile::forUser($request->user()));
        $data = ['unread' => $inbox->unread()];
        if ($request->attributes->has(DesktopDevice::class)) {
            $data += Branding::forDesktop();
            if ($request->boolean('desktop')) {
                $data['desktop'] = DesktopAlerts::poll((string) $request->user()->getAuthIdentifier(),
                    $request->string('after')->toString(), $request->boolean('previews'));
            }
        }
        if (isset($input['page'])) {
            $data['html'] = view('anslet::notification-list', $inbox->page((int) $input['page']))->render();
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function open(Request $request, string $notification): RedirectResponse|JsonResponse
    {
        $inbox = new MentionInbox(Profile::forUser($request->user()));

        $url = $inbox->open($notification);

        return $request->expectsJson() && $request->attributes->has(DesktopDevice::class)
            ? response()->json(compact('url'))->header('Cache-Control', 'private, no-store')
            : redirect($url);
    }
}
