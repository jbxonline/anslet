<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $app_title
 * @property string $primary_light
 * @property string $primary_dark
 * @property string $accent_light
 * @property string $accent_dark
 * @property ?string $logo_id
 * @property ?string $logo_type
 * @property ?string $logo_data
 */
class Branding extends Model
{
    protected $table = 'anslet_branding';

    public $timestamps = false;

    public static function current(): self
    {
        // Only the image request needs the logo bytes.
        return static::query()->findOrFail(1, [
            'id', 'app_title', 'logo_id', 'primary_light', 'primary_dark', 'accent_light', 'accent_dark',
        ]);
    }

    public static function forDesktop(): array
    {
        $branding = static::current();

        return [
            'app_title' => filled($branding->app_title) ? $branding->app_title : config('app.name'),
            'logo_id' => $branding->logo_id,
        ];
    }
}
