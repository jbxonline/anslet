<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $section_id
 * @property string $message
 * @property ?string $event_id
 * @property Carbon $created_at
 */
class FeedEntry extends Model
{
    public const int MAX_LENGTH = 5000;

    public const array MESSAGE_RULES = ['required', 'string', 'max:'.self::MAX_LENGTH, 'regex:/[^\s\p{Z}\p{Cf}]/u'];

    protected $table = 'anslet_feed_entries';

    protected $fillable = ['message', 'event_id'];

    /** @return HasMany<FeedReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(FeedReply::class, 'entry_id');
    }
}
