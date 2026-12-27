<?php

namespace Anslet\Support;

use Anslet\Models\FeedEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class FeedReactions
{
    public const array OPTIONS = ['Like' => '👍', 'Love' => '❤️', 'Celebrate' => '🎉', 'Watching' => '👀'];

    public static function summary(array $entryIds, ?string $userId): Collection
    {
        return DB::table('anslet_feed_reactions')->whereIn('entry_id', $entryIds)
            ->select('entry_id', 'reaction')->groupBy('entry_id', 'reaction')
            ->selectRaw('count(*) as total, max(case when user_id = ? then 1 else 0 end) as mine', [$userId])
            ->get()->groupBy('entry_id')->map->keyBy('reaction');
    }

    public static function toggle(FeedEntry $entry, string $userId, string $reaction): void
    {
        $key = ['entry_id' => $entry->id, 'user_id' => $userId, 'reaction' => $reaction];
        if (! DB::table('anslet_feed_reactions')->where($key)->delete()) {
            DB::table('anslet_feed_reactions')->insert($key);
        }
    }
}
