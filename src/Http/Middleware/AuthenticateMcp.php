<?php

namespace Anslet\Http\Middleware;

use Anslet\Mcp\OAuth\Scope;
use Anslet\Mcp\SectionAccess;
use Anslet\Models\McpConnection;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateMcp
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->header('Authorization', '');
        $connection = preg_match('/\ABearer (anslet_[a-f0-9]{64})\z/i', $header, $matches)
            ? McpConnection::query()->where('token_hash', hash('sha256', $matches[1]))
                ->where('access_expires_at', '>', now())->where('expires_at', '>', now())->first()
            : null;
        $user = $connection?->resource === route('anslet.mcp') ? $connection->owner() : null;
        if (! $user) {
            $challenge = 'Bearer resource_metadata="'.route('anslet.mcp.resource').'", scope="'.Scope::Connect->value.'"';

            return response()->json(['message' => 'Connect to Anslet using OAuth.'], 401)
                ->header('WWW-Authenticate', $challenge.($header ? ', error="invalid_token"' : ''));
        }

        // Set the principal only for this call, without logging into a browser session.
        $guard = auth()->guard();
        $previous = $guard->hasUser() ? $guard->user() : null;
        try {
            $guard->setUser($user);
            $permissions = $connection->permissions;
            $access = SectionAccess::available()->only(array_keys($permissions))
                ->map(fn (SectionAccess $item, int $id) => $item->restrictedTo($permissions[$id]))->filter();
            if ($access->isEmpty()) {
                return response()->json(['message' => 'This connection has no available sections.'], 403);
            }
            $request->attributes->set(SectionAccess::class, $access);
            if (! $connection->last_used_at || $connection->last_used_at->lt(now()->subMinute())) {
                $connection->last_used_at = now();
                $connection->save();
            }

            return $next($request);
        } finally {
            $previous ? $guard->setUser($previous) : $guard->forgetUser();
        }
    }
}
