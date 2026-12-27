<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $section_id
 * @property string $user_id
 * @property int $last_read_message_id
 */
class ChatReader extends Model
{
    protected $table = 'anslet_chat_readers';

    public $timestamps = false;

    protected $fillable = ['section_id', 'user_id', 'last_read_message_id'];

    public static function markRead(Section $section, string $userId, int $messageId): void
    {
        $reader = self::firstOrCreate(
            ['section_id' => $section->id, 'user_id' => $userId],
            ['last_read_message_id' => $messageId],
        );

        // An older history page or a delayed poll must never rewind another tab.
        if ($reader->last_read_message_id < $messageId) {
            self::whereKey($reader->id)->where('last_read_message_id', '<', $messageId)
                ->update(['last_read_message_id' => $messageId]);
        }
    }

    /** @return Collection<int, int> Unread messages from other people by visible channel. */
    public static function alerts(array $sectionIds, string $userId): Collection
    {
        return ChatMessage::query()
            ->leftJoin('anslet_chat_readers as readers', fn ($join) => $join
                ->on('readers.section_id', '=', 'anslet_chat_messages.section_id')
                ->where('readers.user_id', $userId))
            ->whereIn('anslet_chat_messages.section_id', $sectionIds)
            ->where('anslet_chat_messages.user_id', '!=', $userId)
            ->where(fn ($unread) => $unread->whereNull('readers.last_read_message_id')
                ->orWhereColumn('anslet_chat_messages.id', '>', 'readers.last_read_message_id'))
            ->groupBy('anslet_chat_messages.section_id')
            ->select('anslet_chat_messages.section_id')->selectRaw('count(*) as unread')->pluck('unread', 'section_id');
    }
}
