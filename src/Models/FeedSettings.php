<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $section_id
 * @property string $channel
 * @property bool $allow_reactions
 * @property bool $allow_replies
 */
class FeedSettings extends Model
{
    public const array CHANNEL_RULES = ['bail', 'required', 'string', 'max:255', 'regex:/^[a-z]+(?:-[a-z]+)*$/D'];

    protected $table = 'anslet_feed_settings';

    protected $primaryKey = 'section_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['channel', 'allow_reactions', 'allow_replies'];

    protected function casts(): array
    {
        return ['allow_reactions' => 'boolean', 'allow_replies' => 'boolean'];
    }
}
