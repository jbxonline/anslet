<?php

namespace Anslet\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use League\OAuth2\Server\Entities\UserEntityInterface;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;

/**
 * @property int $id
 * @property string $name
 * @property string $client_id
 * @property string $redirect_uri
 * @property string $resource
 * @property string $user_id
 * @property string $owner_hash
 * @property ?string $code_hash
 * @property Carbon $code_expires_at
 * @property ?string $token_hash
 * @property ?Carbon $access_expires_at
 * @property ?string $refresh_hash
 * @property array<int, string> $permissions
 * @property Carbon $expires_at
 * @property ?Carbon $last_used_at
 */
class McpConnection extends Model implements UserEntityInterface
{
    use MassPrunable;

    protected $table = 'anslet_mcp_connections';

    protected $hidden = ['code_hash', 'token_hash', 'refresh_hash', 'owner_hash', 'user_id'];

    protected function casts(): array
    {
        return [
            'permissions' => 'array', 'expires_at' => 'datetime', 'last_used_at' => 'datetime',
            'code_expires_at' => 'datetime', 'access_expires_at' => 'datetime',
        ];
    }

    // The OAuth subject is a single approval, even when a user connects the same client twice.
    public function getIdentifier(): string
    {
        return (string) $this->getKey();
    }

    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<=', now())
            ->orWhere(fn (Builder $query) => $query->whereNull('token_hash')->where('code_expires_at', '<=', now()));
    }

    // Keep identifiers from different guards, providers and user types distinct.
    public static function ownerHash(Authenticatable $user): string
    {
        $guard = auth()->getDefaultDriver();

        return hash('sha256', serialize([$guard, config("auth.guards.$guard.provider"), $user::class, (string) $user->getAuthIdentifier()]));
    }

    public static function provider(): ?UserProvider
    {
        $guard = auth()->guard();

        return method_exists($guard, 'getProvider') && method_exists($guard, 'forgetUser') ? $guard->getProvider() : null;
    }

    public function owner(): ?Authenticatable
    {
        $user = self::provider()?->retrieveById($this->user_id);

        return $user && self::ownerHash($user) === $this->owner_hash ? $user : null;
    }

    /** @return Builder<self> */
    public static function ownedBy(Authenticatable $user): Builder
    {
        return self::query()->where('owner_hash', self::ownerHash($user));
    }

    public static function approve(Authenticatable $user, AuthorizationRequestInterface $authorization, array $permissions, int $days): self
    {
        $connection = new self;
        $connection->user_id = (string) $user->getAuthIdentifier();
        $connection->owner_hash = self::ownerHash($user);
        $connection->client_id = $authorization->getClient()->getIdentifier();
        $connection->name = $authorization->getClient()->getName();
        $connection->redirect_uri = $authorization->getRedirectUri();
        $connection->resource = route('anslet.mcp');
        $connection->permissions = $permissions;
        $connection->expires_at = now()->addDays($days);
        $connection->code_expires_at = now()->addMinutes(5);
        $connection->save();

        return $connection;
    }
}
