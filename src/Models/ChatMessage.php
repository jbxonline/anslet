<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $section_id
 * @property string $user_id
 * @property string $body
 * @property Carbon $created_at
 */
class ChatMessage extends Model
{
    public const int MAX_LENGTH = FeedEntry::MAX_LENGTH;

    protected $table = 'anslet_chat_messages';

    protected $fillable = ['user_id', 'body'];

    protected static function booted(): void
    {
        static::created(function (self $message) {
            // Both sources share the same sequence for history, polling and threads.
            FeedEntry::query()->forceCreate([
                'section_id' => $message->section_id,
                'chat_message_id' => $message->id,
                'message' => '',
            ]);
        });
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
