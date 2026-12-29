<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property bool $root_redirect_enabled
 * @property int|null $root_redirect_section_id
 */
class Settings extends Model
{
    protected $table = 'anslet_settings';

    protected $fillable = ['root_redirect_enabled', 'root_redirect_section_id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'root_redirect_enabled' => 'boolean',
            'root_redirect_section_id' => 'integer',
        ];
    }

    public static function current(): self
    {
        return static::query()->findOrFail(1);
    }
}
