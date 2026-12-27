<?php

namespace Anslet\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $section_id
 * @property string $user_id
 * @property int $last_read_message_id
 * @property int $last_read_update_id
 */
class ChatReader extends Model
{
    protected $table = 'anslet_chat_readers';

    public $timestamps = false;

    protected $fillable = ['section_id', 'user_id', 'last_read_message_id', 'last_read_update_id'];

    public static function markRead(Section $section, string $userId, int $postId, bool $updatesOnly): void
    {
        $column = $updatesOnly ? 'last_read_update_id' : 'last_read_message_id';
        $reader = self::firstOrCreate(
            ['section_id' => $section->id, 'user_id' => $userId],
            ['last_read_message_id' => $updatesOnly ? 0 : $postId, 'last_read_update_id' => $updatesOnly ? $postId : 0],
        );

        // A filtered view must never clear unseen human posts or rewind another tab.
        if ($postId > $reader->$column) {
            self::whereKey($reader->id)->where($column, '<', $postId)->update([$column => $postId]);
        }
    }

    /** @return Collection<int, int> Unread posts from the app and other people by visible channel. */
    public static function alerts(array $sectionIds, string $userId): Collection
    {
        return FeedEntry::query()->from('anslet_feed_entries as posts')
            ->leftJoin('anslet_chat_messages as messages', 'messages.id', '=', 'posts.chat_message_id')
            ->leftJoin('anslet_chat_readers as readers', fn ($join) => $join
                ->on('readers.section_id', '=', 'posts.section_id')->where('readers.user_id', $userId))
            ->whereIn('posts.section_id', $sectionIds)
            ->where(fn ($unread) => $unread->whereNull('readers.id')
                ->orWhereColumn('posts.id', '>', 'readers.last_read_message_id'))
            ->where(fn ($other) => $other->where('messages.user_id', '!=', $userId)
                ->orWhere(fn ($system) => $system->whereNull('posts.chat_message_id')
                    ->where(fn ($unread) => $unread->whereNull('readers.id')
                        ->orWhereColumn('posts.id', '>', 'readers.last_read_update_id'))))
            ->groupBy('posts.section_id')
            ->select('posts.section_id')->selectRaw('count(*) as unread')->pluck('unread', 'section_id');
    }
}
