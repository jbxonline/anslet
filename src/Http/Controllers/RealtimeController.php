<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\ChatReader;
use Anslet\Models\Section;
use Anslet\Support\Profile;
use Anslet\Support\Realtime;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RealtimeController
{
    public const string ASSET = __DIR__.'/../../../resources/dist/realtime.js';

    public function script(): BinaryFileResponse
    {
        abort_if(Realtime::options() === null, 404);

        return response()->file(self::ASSET, ['Content-Type' => 'text/javascript; charset=UTF-8'])
            ->setPrivate()->setMaxAge(3600);
    }

    public function authorize(Request $request): JsonResponse
    {
        abort_if(Realtime::options() === null, 404);
        $input = $request->validate([
            'socket_id' => ['required', 'string', 'max:100', 'regex:/^[0-9]+\.[0-9]+$/D'],
            'channel_name' => ['required', 'string', 'max:100'],
        ]);

        // Never sign a host channel or allow a private subscription to become presence by changing its prefix.
        abort_unless(preg_match('/^(private-anslet\.(?:channel|unread)|presence-anslet\.channel)\.([1-9][0-9]*)$/D', $input['channel_name'], $match), 403);
        $presence = $match[1] === 'presence-anslet.channel';
        abort_if($presence && ! config('anslet.realtime.presence'), 403);
        $section = Section::query()->where('type', SectionType::Channel)->findOrFail($match[2]);
        abort_unless(EnsureCanViewSection::allowed($section), 403);
        $profile = Profile::forUser($request->user());
        abort_unless($profile->canInteract(), 403);

        $data = true;
        if ($presence) {
            $data = Realtime::member($request->user(), $profile, $section->id);
            // The broadcaster also publishes a user_id. Keep the host's login identifier private.
            $request = $request->duplicate();
            $request->setUserResolver(fn () => new GenericUser(['id' => $data['id']]));
        }

        return response()->json(Broadcast::connection()->validAuthenticationResponse($request, $data))
            ->header('Cache-Control', 'private, no-store');
    }

    public function unread(Request $request): JsonResponse
    {
        abort_if(Realtime::options() === null, 404);
        abort_unless(Profile::forUser($request->user())->canInteract(), 403);
        $ids = EnsureCanViewSection::navigationSections()->where('type', SectionType::Channel)->modelKeys();

        return response()->json(ChatReader::alerts($ids, (string) $request->user()->getAuthIdentifier()))
            ->header('Cache-Control', 'private, no-store');
    }
}
