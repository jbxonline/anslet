<?php

namespace Anslet\TicketEmail;

use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class ReceiveTicketReply
{
    /**
     * Trusted mail adapters must authenticate the sender and identify automated mail.
     * Returns true for accepted deliveries, including retries of a previously posted message.
     *
     * @throws Throwable
     */
    public function handle(array $mail): bool
    {
        if (! TicketEmail::available() || ($mail['sender_verified'] ?? null) !== true || ($mail['automated'] ?? null) !== false) {
            return false;
        }

        if (Validator::make($mail, [
            'message_id' => ['required', 'string', 'max:512', 'not_regex:/[\r\n]/'],
            'from' => ['required', 'string', 'max:254', 'email:filter'],
            'to' => ['required', 'string', 'max:254', 'email:filter'],
            'subject' => ['nullable', 'string', 'max:998'],
            'text' => ['nullable', 'string', 'max:131072'],
            'html' => ['nullable', 'string', 'max:131072'],
        ])->fails() || preg_match('/^(?:automatic reply|auto(?:matic)?[ -]?response|out of office|undeliverable)\b/i', trim($mail['subject'] ?? ''))) {
            return false;
        }

        if (! preg_match('/\+([1-9]\d{0,18})-[a-f0-9]{32}@/i', $mail['to'], $matches)) {
            return false;
        }
        $ticketId = (int) $matches[1];
        $sectionId = Ticket::whereKey($ticketId)->value('section_id');
        if (! $sectionId || ($body = ReplyText::extract($mail['text'] ?? null, $mail['html'] ?? null)) === null) {
            return false;
        }

        return DB::transaction(function () use ($ticketId, $sectionId, $body, $mail) {
            $section = Section::query()->lockForUpdate()->find($sectionId);
            /** @var Ticket|null $ticket */
            $ticket = $section?->tickets()->lockForUpdate()->find($ticketId);
            if (! $ticket || ! ($email = TicketEmail::customer($section, $ticket))
                || strcasecmp($email, $mail['from']) !== 0
                || ! hash_equals(TicketEmail::replyAddress($ticket, $email), strtolower($mail['to']))) {
                return false;
            }

            $hash = hash('sha256', trim($mail['message_id']));
            if ($ticket->messages()->where('email_message_hash', $hash)->exists()) {
                return true;
            }

            if ($ticket->closed_at) {
                $ticket->reopen();
            }
            $ticket->appendMessage($body, $ticket->poster_id, $hash);

            return true;
        }, 5);
    }
}
