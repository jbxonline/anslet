<?php

namespace Anslet\Http\Middleware;

use Anslet\Mcp\OAuth\Endpoint;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureMcpEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        // Never construct an OAuth issuer, audience or login redirect from an arbitrary Host header.
        abort_unless(config('anslet.mcp.enabled') === true
            && $request->root() === rtrim(config('app.url'), '/')
            && Endpoint::allows($request->root()), 404);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'");

        return $response;
    }
}
