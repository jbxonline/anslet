<?php

namespace Anslet\Mcp\OAuth;

use League\OAuth2\Server\Entities\ScopeEntityInterface;

enum Scope: string implements ScopeEntityInterface
{
    case Connect = 'mcp:use';

    public function getIdentifier(): string
    {
        return $this->value;
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }
}
