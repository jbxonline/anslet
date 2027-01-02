<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $recent_days
 * @property bool $allow_reactions
 * @property bool $allow_replies
 */
class DirectMessageSettings extends Model
{
    public const int DEFAULT_DAYS = 30;

    protected $table = 'anslet_direct_message_settings';

    protected $primaryKey = 'section_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['recent_days', 'allow_reactions', 'allow_replies'];

    protected function casts(): array
    {
        return ['recent_days' => 'integer', 'allow_reactions' => 'boolean', 'allow_replies' => 'boolean'];
    }
}
