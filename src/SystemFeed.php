<?php

namespace Anslet;

use Anslet\Enums\SectionType;
use Anslet\Models\ChannelSettings;
use Anslet\Models\FeedEntry;
use Anslet\Models\IncomingWebhook;
use Anslet\Models\Section;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class SystemFeed
{
    /** @throws Throwable */
    public function fromWebhook(IncomingWebhook $webhook, string $message): FeedEntry
    {
        Validator::make(compact('message'), ['message' => FeedEntry::MESSAGE_RULES])->validate();

        return DB::transaction(function () use ($webhook, $message) {
            // Bind to the original section even if an admin moves its publishing key.
            $section = Section::query()->where('type', SectionType::Channel)->lockForUpdate()->findOrFail($webhook->section_id);
            $section->channelSettings()->where('allow_system', true)->lockForUpdate()->firstOrFail();
            /** @var IncomingWebhook $sender */
            $sender = $section->webhooks()->where('token_hash', $webhook->token_hash)->lockForUpdate()->findOrFail($webhook->id);

            $entry = new FeedEntry(compact('message'));
            $entry->webhook_sender = $sender->only(['name', 'icon', 'icon_color']);
            $section->posts()->save($entry);
            $sender->last_used_at = now();
            $sender->save();

            return $entry;
        }, 5);
    }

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
