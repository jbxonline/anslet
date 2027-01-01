<?php

namespace Anslet\Mcp\OAuth;

use League\OAuth2\Server\CryptKeyInterface;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\TokenEntityTrait;

final class AccessToken implements AccessTokenEntityInterface
{
    use EntityTrait, TokenEntityTrait;

    private CryptKeyInterface $key;

    public function setPrivateKey(CryptKeyInterface $privateKey): void
    {
        $this->key = $privateKey;
    }

    // Opaque bearer credentials keep identity and permissions entirely server-side.
    public static function bearer(string $identifier, CryptKeyInterface $key): string
    {
        return 'anslet_'.hash_hmac('sha256', $identifier, $key->getKeyContents());
    }

    public function toString(): string
    {
        return self::bearer($this->getIdentifier(), $this->key);
    }
}
