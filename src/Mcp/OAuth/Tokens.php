<?php

namespace Anslet\Mcp\OAuth;

use Anslet\Models\McpConnection;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;

/** One repository per exchange. Lock the approval until all credentials have been rotated. */
final class Tokens implements AccessTokenRepositoryInterface, AuthCodeRepositoryInterface, RefreshTokenRepositoryInterface
{
    private ?McpConnection $grant = null;

    public ?McpConnection $replayed = null;

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new AuthorizationCode;
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        McpConnection::query()->whereKey($authCodeEntity->getUserIdentifier())
            ->update(['code_hash' => hash('sha256', $authCodeEntity->getIdentifier())]);
    }

    public function isAuthCodeRevoked(string $codeId): bool
    {
        $this->grant = McpConnection::query()->where('code_hash', hash('sha256', $codeId))
            ->where('code_expires_at', '>', now())->lockForUpdate()->first();

        return ! $this->grant;
    }

    public function revokeAuthCode(string $codeId): void
    {
        McpConnection::query()->where('code_hash', hash('sha256', $codeId))->update(['code_hash' => null]);
    }

    /** @throws OAuthServerException */
    public function getNewToken(ClientEntityInterface $clientEntity, array $scopes, ?string $userIdentifier = null): AccessTokenEntityInterface
    {
        $token = new AccessToken;
        $token->setClient($clientEntity);
        $token->setUserIdentifier($userIdentifier ?? throw OAuthServerException::invalidGrant());
        foreach ($scopes as $scope) {
            $token->addScope($scope);
        }

        return $token;
    }

    /** @throws OAuthServerException */
    public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void
    {
        $grant = $this->grant;
        if (! $grant || $grant->getIdentifier() !== $accessTokenEntity->getUserIdentifier()
            || $grant->client_id !== $accessTokenEntity->getClient()->getIdentifier()
            || $grant->resource !== route('anslet.mcp') || ! $grant->owner()) {
            throw OAuthServerException::invalidGrant();
        }

        // League measures expires_in against the system clock. Persist that lifetime on Laravel's clock.
        $now = now();
        $issuedAt = time();
        $ttl = min($accessTokenEntity->getExpiryDateTime()->getTimestamp() - $issuedAt, $grant->expires_at->timestamp - $now->timestamp);
        if ($ttl <= 0) {
            throw OAuthServerException::invalidGrant();
        }
        $accessTokenEntity->setExpiryDateTime($accessTokenEntity->getExpiryDateTime()->setTimestamp($issuedAt + $ttl));
        $grant->token_hash = hash('sha256', $accessTokenEntity->toString());
        $grant->access_expires_at = $now->addSeconds($ttl);
        $grant->save();
    }

    public function revokeAccessToken(string $tokenId): void
    {
        McpConnection::query()->where('token_hash', $this->accessHash($tokenId))->update(['token_hash' => null]);
    }

    public function isAccessTokenRevoked(string $tokenId): bool
    {
        return ! McpConnection::query()->where('token_hash', $this->accessHash($tokenId))->exists();
    }

    private function accessHash(string $tokenId): string
    {
        return hash('sha256', AccessToken::bearer($tokenId, new TokenKey));
    }

    public function getNewRefreshToken(): RefreshTokenEntityInterface
    {
        return new RefreshToken;
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
    {
        $refreshTokenEntity->setExpiryDateTime($this->grant->expires_at->toImmutable());
        $this->grant->refresh_hash = hash('sha256', $refreshTokenEntity->getIdentifier());
        $this->grant->save();
    }

    public function revokeRefreshToken(string $tokenId): void
    {
        McpConnection::query()->where('refresh_hash', hash('sha256', $tokenId))->update(['refresh_hash' => null]);
    }

    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        // League already authenticated the envelope and bound it to the requesting client.
        [$id] = explode('.', $tokenId, 2);
        $this->grant = McpConnection::query()->lockForUpdate()->find($id);
        if (! $this->grant || $this->grant->expires_at->lte(now())) {
            return true;
        }
        if (! hash_equals((string) $this->grant->refresh_hash, hash('sha256', $tokenId))) {
            $this->replayed = $this->grant;

            return true;
        }

        return false;
    }
}
