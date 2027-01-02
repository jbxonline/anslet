<?php

namespace Anslet\Http\Middleware;

use Anslet\Mcp\OAuth\Endpoint;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureDesktopEnabled
{
    public static function enabled(Request $request): bool
    {
        return config('anslet.desktop.enabled') === true
            && $request->root() === rtrim(config('app.url'), '/')
            && Endpoint::allows($request->root());
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::enabled($request), 404);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'none'");

        return $response;
    }
}
