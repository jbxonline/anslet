<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $topic_id
 * @property string $user_id
 * @property int $last_read_message_id
 * @property bool $is_subscribed
 */
class ForumReader extends Model
{
    protected $table = 'anslet_forum_readers';

    public $timestamps = false;

    protected $fillable = ['user_id', 'last_read_message_id', 'is_subscribed'];

    public static function markRead(ForumTopic $topic, string $userId, int $messageId): void
    {
        $readers = $topic->readers();
        /** @var self $reader */
        $reader = $readers->firstOrCreate(
            ['user_id' => $userId],
            ['last_read_message_id' => $messageId],
        );

        // An older page or a slower concurrent poll must never rewind another tab's progress.
        if ($reader->last_read_message_id < $messageId) {
            self::whereKey($reader->id)->where('last_read_message_id', '<', $messageId)
                ->update(['last_read_message_id' => $messageId]);
        }
    }

    /** @return Collection<int, int> Unread followed topics by visible forum. */
    public static function alerts(array $sectionIds, string $userId): Collection
    {
        return ForumTopic::query()->whereIn('section_id', $sectionIds)
            ->join('anslet_forum_readers', 'anslet_forum_readers.topic_id', '=', 'anslet_forum_topics.id')
            ->where('anslet_forum_readers.user_id', $userId)->where('is_subscribed', true)
            ->whereHas('visibleMessages', fn ($messages) => $messages
                ->where('anslet_forum_messages.user_id', '!=', $userId)
                ->whereColumn('anslet_forum_messages.id', '>', 'anslet_forum_readers.last_read_message_id'))
            ->groupBy('section_id')->selectRaw('section_id, count(*) as unread')->pluck('unread', 'section_id');
    }
}
