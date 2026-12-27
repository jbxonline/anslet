<?php

namespace Anslet\Http\Middleware;

use Anslet\Enums\DashboardAccess;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::allowed($request->user()), 403);

        return $next($request);
    }

    public static function allowed(?Authenticatable $user): bool
    {
        return DashboardAccess::Admin->allows($user);
    }
}
