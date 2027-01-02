<?php

namespace Anslet\Models;

use Anslet\Enums\SectionType;
use Anslet\Support\DesktopAlerts;
use Anslet\Support\MentionDirectory;
use Anslet\Support\MessageMarkdown;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use League\CommonMark\Exception\CommonMarkException;

/**
 * @property int $id
 * @property string $user_id
 * @property ?int $chat_message_id
 * @property ?int $forum_message_id
 * @property Carbon $created_at
 * @property ?Carbon $read_at
 * @property ?int $channel_id
 * @property ?int $forum_id
 * @property ?int $topic_id
 * @property ?string $title
 * @property ?string $chat_author
 * @property ?string $forum_author
 */
class Mention extends Model
{
    protected $table = 'anslet_mentions';

    public const null UPDATED_AT = null;

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /** @throws CommonMarkException */
    public static function record(Section $section, ChatMessage|ForumMessage $message): void
    {
        $handles = str_contains($message->body, '@') ? (new MessageMarkdown(mentions: true))->handles($message->body) : [];
        $recipients = $handles ? MentionDirectory::recipients($section, $handles) : [];
        if ($recipients) {
            $key = $message instanceof ChatMessage ? 'chat_message_id' : 'forum_message_id';
            self::insert(array_map(fn ($id) => [
                'user_id' => $id, $key => $message->id, 'created_at' => $message->created_at,
            ], $recipients));
        }
        DesktopAlerts::conversation($section, $message, $recipients);
    }

    /** @param Collection<int, Section> $sections */
    public static function visibleTo(string $userId, Collection $sections): Builder
    {
        // Resolve the source on every read so moderation and audience changes also apply to the bell.
        return self::query()->where('anslet_mentions.user_id', $userId)
            ->leftJoin('anslet_chat_messages as chat', 'chat.id', '=', 'anslet_mentions.chat_message_id')
            ->leftJoin('anslet_forum_messages as reply', 'reply.id', '=', 'anslet_mentions.forum_message_id')
            ->leftJoin('anslet_forum_topics as topic', 'topic.id', '=', 'reply.topic_id')
            ->where(fn ($visible) => $visible
                ->whereIn('chat.section_id', $sections->where('type', SectionType::Channel)->modelKeys())
                ->orWhere(fn ($forum) => $forum->where('reply.is_hidden', false)
                    ->whereIn('topic.section_id', $sections->where('type', SectionType::Forum)->modelKeys())))
            ->select('anslet_mentions.*', 'chat.section_id as channel_id', 'topic.section_id as forum_id',
                'topic.title', 'reply.topic_id', 'chat.user_id as chat_author', 'reply.user_id as forum_author');
    }
}
