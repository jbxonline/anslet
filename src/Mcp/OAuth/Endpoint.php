<?php

namespace Anslet\Mcp\OAuth;

final class Endpoint
{
    // Only local clients and development servers may use HTTP.
    public static function allows(string $uri): bool
    {
        if (! filter_var($uri, FILTER_VALIDATE_URL) || strpbrk($uri, '#\\*') !== false) {
            return false;
        }
        $parts = parse_url($uri);
        if (isset($parts['user']) || ! isset($parts['host'])) {
            return false;
        }
        parse_str($parts['query'] ?? '', $query);
        if (array_intersect(['code', 'state', 'iss', 'error'], array_keys($query))) {
            return false;
        }

        return $parts['scheme'] === 'https' || ($parts['scheme'] === 'http'
            && in_array($parts['host'], ['localhost', '127.0.0.1', '[::1]'], true));
    }
}
