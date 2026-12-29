<?php

namespace Anslet\Http\Controllers;

use Anslet\TicketEmail\ReceiveTicketReply;
use Anslet\TicketEmail\TicketEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class TicketEmailController
{
    /** @throws Throwable */
    public function __invoke(Request $request, ReceiveTicketReply $receiver): Response
    {
        $secret = config('anslet.ticket_email.webhook_secret');
        if (! TicketEmail::available() || ! is_string($secret) || strlen($secret) < TicketEmail::MIN_WEBHOOK_SECRET_LENGTH) {
            return response('', 404);
        }
        $body = $request->getContent();
        if (strlen($body) > 262144) {
            return response('', 413);
        }

        $timestamp = $request->header('X-Anslet-Timestamp', '');
        if (! ctype_digit($timestamp) || abs(now()->timestamp - (int) $timestamp) > 300
            || ! hash_equals(hash_hmac('sha256', $timestamp.'.'.$body, $secret), $request->header('X-Anslet-Signature', ''))) {
            return response('', 401);
        }

        // Decode only the exact bytes authenticated above. Query parameters cannot supply mail fields.
        $mail = json_decode($body, true, 8);

        return response('', $request->isJson() && is_array($mail) && $receiver->handle($mail) ? 204 : 422);
    }
}
