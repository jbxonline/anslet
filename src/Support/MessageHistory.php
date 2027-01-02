<?php

namespace Anslet\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

final class MessageHistory
{
    public const int PAGE_SIZE = 50;

    public static function page(Request $request, HasMany $messages, ?HasMany $visible = null, string $linkColumn = 'id'): CursorPaginator
    {
        $match = null;
        if ($request->has('message')) {
            /** @var Model $match */
            $match = (clone ($visible ?? $messages))->where($linkColumn, $request->integer('message'))->firstOrFail();
        }

        return self::around($messages, $match?->getKey());
    }

    public static function around(HasMany $messages, ?int $id, string $cursorName = 'cursor'): CursorPaginator
    {
        // Keep the latest page when it already includes the selected message.
        $cursor = null;
        if ($id !== null && (clone $messages)->where('id', '>', $id)->offset(self::PAGE_SIZE - 1)->limit(1)->exists()) {
            $cursor = new Cursor(['id' => $id + 1]);
        }

        return $messages->latest('id')->cursorPaginate(self::PAGE_SIZE, cursorName: $cursorName, cursor: $cursor);
    }
}
