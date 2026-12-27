<?php

namespace Anslet;

use Anslet\Enums\SectionType;
use Anslet\Models\FeedEntry;
use Anslet\Models\FeedSettings;
use Anslet\Models\Section;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class SystemFeed
{
    /** @throws Throwable */
    public function alert(string $channel, string $message, ?string $eventId = null): FeedEntry
    {
        Validator::make(compact('channel', 'message', 'eventId'), [
            'channel' => FeedSettings::CHANNEL_RULES,
            'message' => FeedEntry::MESSAGE_RULES,
            'eventId' => [$eventId === null ? 'nullable' : 'required', 'string', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($channel, $message, $eventId) {
            // Lock in the same order as section edits, then verify the channel still belongs here.
            $section = Section::query()->where('type', SectionType::SystemFeed)->where('is_active', true)
                ->whereHas('feedSettings', fn ($settings) => $settings->where('channel', $channel))
                ->lockForUpdate()->firstOrFail();
            $section->feedSettings()->where('channel', $channel)->lockForUpdate()->firstOrFail();

            $entries = $section->feedEntries();

            return $eventId === null
                ? $entries->create(compact('message'))
                : $entries->firstOrCreate(['event_id' => $eventId], compact('message'));
        }, 5);
    }
}
