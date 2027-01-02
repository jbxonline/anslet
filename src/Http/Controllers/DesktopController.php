<?php

namespace Anslet\Http\Controllers;

use Anslet\Models\Branding;
use Anslet\Models\DesktopDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Random\RandomException;
use Symfony\Component\HttpFoundation\Cookie;

final class DesktopController
{
    /** @throws RandomException */
    public function show(Request $request): Response
    {
        $query = validator($request->query(), [
            'port' => ['required', 'integer', 'between:1024,65535'],
            'state' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'code_challenge_method' => ['required', 'in:S256'],
            'code_challenge' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{43}$/D'],
        ]);
        abort_if($query->fails(), 400);
        $user = $request->user();
        abort_unless(DesktopDevice::allowed($user), 403);
        $nonce = bin2hex(random_bytes(32));
        $pending = $request->session()->get('anslet.desktop.pending', []);
        $pending[$nonce] = [
            'query' => $query->validated(),
            'owner' => DesktopDevice::fingerprint($user),
            'expires' => now()->addMinutes(10)->timestamp,
        ];
        $request->session()->put('anslet.desktop.pending', array_slice($pending, -5, null, true));

        return response()->view('anslet::desktop.authorize', compact('user', 'nonce'));
    }

    /** @throws RandomException */
    public function decide(Request $request): RedirectResponse
    {
        $nonce = $request->post('nonce');
        abort_unless(is_string($nonce) && preg_match('/^[a-f0-9]{64}$/D', $nonce), 400);
        $pending = $request->session()->pull('anslet.desktop.pending.'.$nonce);
        $user = $request->user();
        abort_unless($pending && $pending['expires'] > now()->timestamp
            && hash_equals($pending['owner'], DesktopDevice::fingerprint($user)), 419);
        $query = $pending['query'];
        $params = ['iss' => route('anslet.desktop.authorize'), 'state' => $query['state']];
        if ($request->post('decision') === 'allow') {
            abort_unless(DesktopDevice::allowed($user), 403);
            foreach (DesktopDevice::versions($user) as $key => $version) {
                abort_unless($request->session()->get($key) === $version, 403);
            }
            $params['code'] = bin2hex(random_bytes(32));
            Cache::put($this->codeKey($params['code']), [
                'query' => $query,
                'owner' => $pending['owner'],
                'user' => (string) $user->getAuthIdentifier(),
            ], 60);
        } else {
            $params['error'] = 'access_denied';
        }

        // A client can pick only its ephemeral port, never a redirect host or path.
        $callback = 'http://127.0.0.1:'.(int) $query['port'].'/anslet/callback';

        return redirect()->away($callback.'?'.http_build_query($params), 303);
    }

    public function status(Request $request): JsonResponse
    {
        return response()->json([
            'authenticated' => $request->attributes->has(DesktopDevice::class),
            'csrf' => $request->session()->token(),
            'login' => Route::has('login') ? route('login') : null,
            ...Branding::forDesktop(),
        ]);
    }

    /** @throws RandomException */
    public function exchange(Request $request): JsonResponse
    {
        abort_unless($request->isJson() && $request->expectsJson() && ! $request->user(), 400);
        $input = validator($request->json()->all(), [
            'code' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'state' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'port' => ['required', 'integer', 'between:1024,65535'],
            'code_verifier' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{43,128}$/D'],
        ]);
        abort_if($input->fails(), 400);
        $values = $input->validated();
        $key = $this->codeKey($values['code']);
        $grant = Cache::lock($key.':lock', 10)->get(function () use ($key, $values) {
            $grant = Cache::get($key);
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $values['code_verifier'], true)), '+/', '-_'), '=');
            abort_unless($grant && hash_equals($grant['query']['code_challenge'], $challenge)
                && hash_equals($grant['query']['state'], $values['state'])
                && (int) $grant['query']['port'] === (int) $values['port'], 403);
            abort_unless(Cache::forget($key), 403);

            return $grant;
        });
        abort_unless($grant, 403);
        $user = auth()->guard()->getProvider()->retrieveById($grant['user']);
        abort_unless($user && hash_equals($grant['owner'], DesktopDevice::fingerprint($user))
            && DesktopDevice::allowed($user), 403);

        $token = bin2hex(random_bytes(32));
        $device = new DesktopDevice;
        $device->user_id = $grant['user'];
        $device->owner_hash = $grant['owner'];
        $device->token_hash = hash('sha256', $token);
        $device->save();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Desktop persists this credential in OS-backed storage between sessions.
        return response()->json(['connected' => true])->cookie(
            Cookie::create(DesktopDevice::cookie(), $token, secure: true)
        );
    }

    public function disconnect(Request $request): JsonResponse
    {
        $device = $request->attributes->get(DesktopDevice::class);
        abort_unless($device, 403);
        $device->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['connected' => false])
            ->cookie(Cookie::create(DesktopDevice::cookie(), '', 1, secure: true));
    }

    public function devices(Request $request): Response
    {
        $devices = DesktopDevice::query()->where('owner_hash', DesktopDevice::fingerprint($request->user()))
            ->latest('id')->get();

        return response()->view('anslet::desktop.devices', compact('devices'));
    }

    public function revoke(Request $request, int $device): RedirectResponse
    {
        DesktopDevice::query()->where('owner_hash', DesktopDevice::fingerprint($request->user()))
            ->findOrFail($device)->delete();

        return to_route('anslet.desktop.devices')->with('anslet.device_revoked', true);
    }

    private function codeKey(string $code): string
    {
        return 'anslet:desktop:'.hash('sha256', route('anslet.desktop.authorize').':'.$code);
    }
}
