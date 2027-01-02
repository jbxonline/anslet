<?php

namespace Anslet\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * @property int $id
 * @property string $user_id
 * @property string $owner_hash
 * @property string $token_hash
 */
final class DesktopDevice extends Model
{
    protected $hidden = ['token_hash', 'owner_hash'];

    protected $table = 'anslet_desktop_devices';

    public static function cookie(): string
    {
        return '__Host-anslet_device_'.substr(hash('sha256', route('anslet.desktop.session')), 0, 16);
    }

    public static function versions(Authenticatable $user): array
    {
        return array_map(fn ($attribute) => $user->{$attribute} ?? abort(403), config('anslet.desktop.session_versions', []));
    }

    // Bind authorisation to the specific install, account and security version.
    public static function fingerprint(Authenticatable $user): string
    {
        $guard = auth()->getDefaultDriver();

        return hash_hmac('sha256', serialize([
            route('anslet.desktop.session'), $guard, config("auth.guards.$guard.provider"),
            $user::class, (string) $user->getAuthIdentifier(), $user->getAuthPassword(), self::versions($user),
        ]), config('app.key'));
    }

    public static function allowed(Authenticatable $user): bool
    {
        return ! Gate::has('anslet.connect-desktop') || Gate::forUser($user)->allows('anslet.connect-desktop');
    }

    public static function active(string $token): ?self
    {
        return self::query()->where('token_hash', hash('sha256', $token))->first();
    }
}
