<?php

namespace Anslet\Http\Middleware;

use Anslet\Enums\DashboardAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCanManageRoles
{
    public static function allowed(): bool
    {
        return DashboardAccess::ManageRoles->allows(auth()->user());
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::allowed(), 403);

        return $next($request);
    }
}
