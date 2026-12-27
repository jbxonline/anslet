<?php

namespace Anslet\Support;

use Anslet\Models\ForumMessage;
use Anslet\Models\Section;
use Illuminate\Contracts\Pagination\Paginator;

final class ForumTopics
{
    public static function page(Section $section, ?string $userId, string $query, bool $archived, bool $following): Paginator
    {
        $topics = $section->topics()->select('anslet_forum_topics.*')
            ->with('openingMessage')->withCount('visibleMessages')
            ->withMax('visibleMessages', 'id')->withMax('visibleMessages', 'created_at')
            ->withCasts(['visible_messages_max_created_at' => 'datetime']);

        if ($userId !== null) {
            $topics->leftJoin('anslet_forum_readers', fn ($join) => $join
                ->on('anslet_forum_readers.topic_id', '=', 'anslet_forum_topics.id')
                ->where('anslet_forum_readers.user_id', $userId))
                ->addSelect('anslet_forum_readers.is_subscribed')
                ->withCount(['visibleMessages as unread_count' => fn ($messages) => $messages
                    ->where('anslet_forum_messages.user_id', '!=', $userId)
                    ->where(fn ($unread) => $unread->whereNull('anslet_forum_readers.last_read_message_id')
                        ->orWhereColumn('anslet_forum_messages.id', '>', 'anslet_forum_readers.last_read_message_id'))]);
        }

        if ($following) {
            $topics->where('is_subscribed', true)->orderBy('is_archived');
        } else {
            $topics->where('is_archived', $archived);
        }
        if (! $archived) {
            $topics->orderByDesc('is_pinned');
        }

        if ($query !== '') {
            // Match the literal phrase, including SQL wildcard characters, in the current forum only.
            $pattern = '%'.strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $match = ForumMessage::query()->select('id')->whereColumn('topic_id', 'anslet_forum_topics.id')
                ->where('is_hidden', false)->whereRaw("lower(body) like lower(?) escape '!'", [$pattern]);
            $topics->where(fn ($results) => $results->whereRaw("lower(title) like lower(?) escape '!'", [$pattern])
                ->orWhereExists(clone $match))
                ->addSelect(['match_id' => $match->latest('id')->limit(1)]);
        }

        $filters = array_filter(['archived' => (int) $archived, 'following' => (int) $following]);
        if ($query !== '') {
            $filters['query'] = $query;
        }

        return $topics->orderByDesc('visible_messages_max_id')->orderByDesc('anslet_forum_topics.id')
            ->simplePaginate(20)->appends($filters);
    }
}
