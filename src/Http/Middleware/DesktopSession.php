<?php

namespace Anslet\Http\Middleware;

use Anslet\Models\DesktopDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class DesktopSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! EnsureDesktopEnabled::enabled($request) || ! ($token = $request->cookie(DesktopDevice::cookie()))
            || $request->user()) {
            return $next($request);
        }

        $device = DesktopDevice::active($token);
        $guard = auth()->guard();
        $user = $device ? $guard->getProvider()->retrieveById($device->user_id) : null;
        if (! $user || ! hash_equals($device->owner_hash, DesktopDevice::fingerprint($user)) || ! DesktopDevice::allowed($user)) {
            return $next($request);
        }

        // Never persist the host guard's login key or a recent-MFA assertion.
        // Only Anslet routes have this middleware, including custom section URLs.
        $request->attributes->set(DesktopDevice::class, $device);
        $request->session()->put(DesktopDevice::versions($user));
        try {
            $guard->setUser($user);

            return $next($request);
        } finally {
            $guard->forgetUser();
        }
    }
}
