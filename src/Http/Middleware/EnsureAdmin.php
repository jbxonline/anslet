<?php

namespace Anslet\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Spatie\Permission\Traits\HasRoles;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($this->hasAdminEmail($user) || $this->hasAdminRole($user), 403);

        return $next($request);
    }

    private function hasAdminEmail(Authenticatable $user): bool
    {
        $emails = config('anslet.admins.emails');
        $email = $user->email ?? null;

        return is_array($emails) && is_string($email) && filled($email)
            && in_array($email, $emails, true)
            && (! $user instanceof MustVerifyEmail || $user->hasVerifiedEmail());
    }

    private function hasAdminRole(Authenticatable $user): bool
    {
        $role = config('anslet.admins.role');

        return is_string($role) && filled($role)
            && in_array(HasRoles::class, class_uses_recursive($user), true)
            && method_exists($user, 'hasRole')
            && $user->hasRole($role, auth()->getDefaultDriver());
    }
}
