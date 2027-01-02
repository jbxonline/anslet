<?php

namespace Anslet\Models;

use Anslet\Support\DesktopAlerts;
use Anslet\Support\Realtime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $section_id
 * @property ?int $chat_message_id
 * @property ?ChatMessage $chatMessage
 * @property string $message
 * @property ?string $event_id
 * @property array<string, string|null>|null $webhook_sender
 * @property Carbon $created_at
 */
class FeedEntry extends Model
{
    public const int MAX_LENGTH = 5000;

    public const array MESSAGE_RULES = ['required', 'string', 'max:'.self::MAX_LENGTH, 'regex:/[^\s\p{Z}\p{Cf}]/u'];

    protected $table = 'anslet_feed_entries';

    protected $fillable = ['message', 'event_id'];

    protected function casts(): array
    {
        return ['webhook_sender' => 'array'];
    }

    protected static function booted(): void
    {
        static::created(function (self $entry) {
            Realtime::changed($entry->section_id, 'post');
            if ($entry->chat_message_id === null) {
                DesktopAlerts::send($entry->section_id, 'announcement', $entry->id, null);
            }
        });
    }

    /** @return BelongsTo<ChatMessage, $this> */
    public function chatMessage(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class);
    }

    /** @return HasMany<FeedReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(FeedReply::class, 'entry_id');
    }
}
