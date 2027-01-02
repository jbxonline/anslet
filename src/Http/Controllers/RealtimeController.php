<?php

namespace Anslet\Http\Controllers;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\ChatReader;
use Anslet\Models\DesktopDevice;
use Anslet\Models\Section;
use Anslet\Support\DesktopAlerts;
use Anslet\Support\MemberDirectory;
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

        if (str_starts_with($input['channel_name'], 'private-anslet.desktop.')) {
            $name = DesktopAlerts::channel((string) $request->user()->getAuthIdentifier());
            abort_unless($request->attributes->has(DesktopDevice::class) && hash_equals('private-'.$name, $input['channel_name']), 403);

            return $this->signed($request, true);
        }

        if (preg_match('/^private-anslet\.(direct|inbox)\.([1-9][0-9]*)\.[a-f0-9]{48}$/D', $input['channel_name'], $match)) {
            $section = Section::query()->where('type', SectionType::DirectMessages)->findOrFail($match[2]);
            abort_unless(EnsureCanViewSection::allowed($section) && Profile::forUser($request->user())->canDirectMessage(), 403);
            $member = $match[1] === 'direct' ? $request->input('member') : null;
            abort_if($match[1] === 'direct' && ! is_string($member), 403);
            $name = Realtime::direct($section->id, (string) $request->user()->getAuthIdentifier(), $member);
            abort_unless(hash_equals('private-'.$name, $input['channel_name']), 403);
            abort_if($member !== null && ! MemberDirectory::recipient($section, $member), 403);

            return $this->signed($request, true);
        }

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

        return $this->signed($request, $data);
    }

    private function signed(Request $request, bool|array $data): JsonResponse
    {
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
