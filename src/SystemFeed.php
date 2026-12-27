<?php

namespace Anslet;

use Anslet\Enums\SectionType;
use Anslet\Models\ChannelSettings;
use Anslet\Models\FeedEntry;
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
            'channel' => ChannelSettings::PUBLISHING_KEY_RULES,
            'message' => FeedEntry::MESSAGE_RULES,
            'eventId' => [$eventId === null ? 'nullable' : 'required', 'string', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($channel, $message, $eventId) {
            // Lock in the same order as section edits, then verify the channel still belongs here.
            $section = Section::query()->where('type', SectionType::Channel)
                ->whereHas('channelSettings', fn ($settings) => $settings->where('publishing_key', $channel)->where('allow_system', true))
                ->lockForUpdate()->firstOrFail();
            $section->channelSettings()->where('publishing_key', $channel)->where('allow_system', true)->lockForUpdate()->firstOrFail();

            $entries = $section->posts();

            return $eventId === null
                ? $entries->create(compact('message'))
                : $entries->firstOrCreate(['event_id' => $eventId], compact('message'));
        }, 5);
    }
}
