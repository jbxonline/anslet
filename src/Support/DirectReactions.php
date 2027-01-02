<?php

namespace Anslet\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonException;

final class DirectReactions
{
    public const string PALETTE = __DIR__.'/../../resources/dist/emoji.json';

    /** @throws JsonException */
    public static function toggle(int $message, string $emoji): void
    {
        $palette = json_decode(file_get_contents(self::PALETTE), true, flags: JSON_THROW_ON_ERROR);
        if (! isset($palette[$emoji])) {
            throw ValidationException::withMessages(['reaction' => 'Choose an emoji from the palette.']);
        }

        $key = ['message_id' => $message, 'user_id' => (string) auth()->id(), 'reaction' => bin2hex($emoji)];
        if (! DB::table('anslet_direct_reactions')->where($key)->delete()) {
            DB::table('anslet_direct_reactions')->insert($key);
        }
    }

    /** Only pass IDs from the current two-person conversation. */
    public static function summary(array $ids): Collection
    {
        if (! $ids) {
            return collect();
        }

        return DB::table('anslet_direct_reactions')->whereIn('message_id', $ids)
            ->select('message_id', 'reaction')->groupBy('message_id', 'reaction')
            ->selectRaw('count(*) as total, max(case when user_id = ? then 1 else 0 end) as mine', [(string) auth()->id()])
            ->orderBy('reaction')->get()->groupBy('message_id')
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($row) => [hex2bin($row->reaction) => [
                'total' => (int) $row->total, 'mine' => (bool) $row->mine,
            ]]));
    }
}
