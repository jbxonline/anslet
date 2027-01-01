<?php

namespace Anslet\Http\Controllers;

use Anslet\Models\FeedEntry;
use Anslet\Models\IncomingWebhook;
use Anslet\Support\SlackMessage;
use Anslet\SystemFeed;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

final class SlackWebhookController
{
    private const int MAX_BYTES = 262144;

    /** @throws Throwable */
    public function __invoke(Request $request, SystemFeed $feed, string $token): Response
    {
        $webhook = IncomingWebhook::query()->where('token_hash', hash('sha256', $token))->first();
        $limit = 'anslet:slack:'.($webhook ? $webhook->id : 'unknown:'.$request->ip());
        if (RateLimiter::increment($limit) > 60) {
            return $this->reply('rate_limited', 429)->header('Retry-After', max(1, RateLimiter::availableIn($limit)));
        }
        if (! $webhook) {
            return $this->reply('no_service', 404);
        }

        // Older Slack integrations put the JSON in a single form field.
        $raw = $request->getContent();
        $body = $request->getContentTypeFormat() === 'form'
            ? ($request->request->all()['payload'] ?? $raw) : $raw;
        if (max((int) $request->header('Content-Length'), strlen($raw), is_string($body) ? strlen($body) : 0) > self::MAX_BYTES) {
            return $this->reply('invalid_payload', 413);
        }
        $payload = is_string($body) ? json_decode($body, false, 32) : null;
        if (! $payload instanceof stdClass || isset($payload->thread_ts)
            || (isset($payload->text) && ! is_string($payload->text))
            || ! is_array($payload->blocks ?? []) || ! is_array($payload->attachments ?? [])) {
            return $this->reply('invalid_payload', 400);
        }
        if (count($payload->attachments ?? []) > 100) {
            return $this->reply('too_many_attachments', 400);
        }

        $message = SlackMessage::markdown($payload);
        if (str_contains($message, "\0")) {
            return $this->reply('invalid_payload', 400);
        }
        if (mb_strlen($message) > FeedEntry::MAX_LENGTH) {
            return $this->reply('msg_too_long', 400);
        }
        try {
            $feed->fromWebhook($webhook, $message);
        } catch (ModelNotFoundException) {
            return $this->reply('no_service', 404);
        } catch (ValidationException) {
            return $this->reply('no_text', 400);
        }

        return $this->reply('ok', 200);
    }

    private function reply(string $body, int $status): Response
    {
        return response($body, $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
