<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use League\OAuth2\Server\Entities\ClientEntityInterface;

/**
 * A registration identifies a client. It grants no access to a user or section.
 *
 * @property string $id
 * @property string $name
 * @property list<string> $redirect_uris
 * @property string $auth_method
 * @property ?string $secret_hash
 * @property bool $refreshable
 * @property Carbon $created_at
 */
final class McpClient extends Model implements ClientEntityInterface
{
    use HasUuids, MassPrunable;

    protected $table = 'anslet_mcp_clients';

    protected $hidden = ['secret_hash'];

    protected function casts(): array
    {
        return ['redirect_uris' => 'array', 'refreshable' => 'boolean'];
    }

    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(30))
            ->whereNotIn('id', McpConnection::query()->select('client_id'));
    }

    public function getIdentifier(): string
    {
        return $this->getKey();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getRedirectUri(): array
    {
        return $this->redirect_uris;
    }

    public function isConfidential(): bool
    {
        return $this->auth_method !== 'none';
    }

    public function supportsGrantType(string $grantType): bool
    {
        return $grantType === 'authorization_code' || ($grantType === 'refresh_token' && $this->refreshable);
    }
}
