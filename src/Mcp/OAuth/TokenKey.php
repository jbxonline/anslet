<?php

namespace Anslet\Mcp\OAuth;

use League\OAuth2\Server\CryptKeyInterface;

/** In-memory keys for this MCP resource, isolated from the host's other OAuth servers. */
final class TokenKey implements CryptKeyInterface
{
    public function derive(string $purpose): string
    {
        return hash_hkdf('sha256', app('encrypter')->getKey(), 32, 'anslet.mcp.'.$purpose.':'.route('anslet.mcp'));
    }

    public function getKeyContents(): string
    {
        return $this->derive('access');
    }

    public function getKeyPath(): string
    {
        return '';
    }

    public function getPassPhrase(): ?string
    {
        return null;
    }
}
