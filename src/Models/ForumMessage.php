<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $topic_id
 * @property string $user_id
 * @property string $body
 * @property bool $is_hidden
 * @property Carbon $created_at
 * @property ForumTopic $topic
 */
class ForumMessage extends Model
{
    public const int MAX_LENGTH = 5000;

    protected $table = 'anslet_forum_messages';

    protected $fillable = ['user_id', 'body'];

    protected function casts(): array
    {
        return ['is_hidden' => 'boolean'];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(ForumTopic::class, 'topic_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ForumReport::class, 'message_id');
    }

    public static function reportedIn(Section $section): Builder
    {
        return self::whereIn('topic_id', $section->topics()->select('id'))->whereHas('reports');
    }
}
