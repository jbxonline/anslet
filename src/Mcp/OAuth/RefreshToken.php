<?php

namespace Anslet\Mcp\OAuth;

use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\Traits\RefreshTokenTrait;

final class RefreshToken implements RefreshTokenEntityInterface
{
    use EntityTrait, RefreshTokenTrait;

    // Inside League's authenticated envelope, retain the grant ID to detect reuse after rotation.
    public function getIdentifier(): string
    {
        return $this->getAccessToken()->getUserIdentifier().'.'.$this->identifier;
    }
}
