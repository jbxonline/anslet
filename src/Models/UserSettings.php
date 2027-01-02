<?php

namespace Anslet\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

class UserSettings extends Model
{
    public const array THEMES = ['default', 'ocean', 'lilac', 'grove', 'rose', 'paper'];

    protected $table = 'anslet_user_settings';

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['user_id', 'theme'];

    public static function themeFor(?Authenticatable $user): string
    {
        if (! $user) {
            return 'default';
        }

        $theme = self::query()->whereKey((string) $user->getAuthIdentifier())->value('theme');

        return in_array($theme, self::THEMES, true) ? $theme : 'default';
    }
}
