<?php

namespace Anslet\Mcp\OAuth;

use Anslet\Models\McpClient;
use Illuminate\Support\Str;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use League\OAuth2\Server\Repositories\ScopeRepositoryInterface;

final class Clients implements ClientRepositoryInterface, ScopeRepositoryInterface
{
    public function getClientEntity(string $clientIdentifier): ?McpClient
    {
        if (! Str::isUuid($clientIdentifier)) {
            return null;
        }
        $client = McpClient::query()->whereKey($clientIdentifier)->first();
        if ($client && ! $client->isConfidential() && request()->routeIs('anslet.mcp.token')
            && (request()->hasHeader('Authorization') || request()->post('client_secret') !== null)) {
            return null;
        }

        return $client?->id === $clientIdentifier ? $client : null;
    }

    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool
    {
        $client = $this->getClientEntity($clientIdentifier);
        $method = request()->headers->has('Authorization') ? 'client_secret_basic' : 'client_secret_post';

        return $client && $client->auth_method === $method && $client->secret_hash !== null && $clientSecret !== null
            && hash_equals($client->secret_hash, hash('sha256', $clientSecret));
    }

    public function getScopeEntityByIdentifier(string $identifier): ?Scope
    {
        return Scope::tryFrom($identifier);
    }

    public function finalizeScopes(array $scopes, string $grantType, ClientEntityInterface $clientEntity, ?string $userIdentifier = null, ?string $authCodeId = null): array
    {
        // Section grants are fixed by the approval, never by client-supplied scopes.
        return $scopes;
    }
}
