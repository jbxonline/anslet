# Ticket email

Ticket email is optional. Choose one incoming mail integration per installation. All three support the same customer notifications and conversations.

| Integration | Use it when |
| --- | --- |
| [Cloudflare Email Worker](../../resources/cloudflare/ticket-replies/README.md) | Cloudflare can receive the reply domain’s mail. The package includes a deployable Worker, tests and installation instructions. |
| [Signed webhook](#signed-webhook) | Your existing incoming mail service can submit JSON to an HTTPS endpoint, directly or through an adapter. |
| [PHP service](#php-service) | Your Laravel application already authenticates and processes incoming mail. |

## Configure Laravel

Run `php artisan migrate`. Existing sections keep email off. Use an existing Laravel mailer that supports a different `Reply-To` on each message. If your application already sends through Cloudflare, keep that configuration. The Laravel mailer name is whatever your host defines in `config/mail.php`.

```dotenv
ANSLET_TICKET_EMAIL_ENABLED=true
ANSLET_TICKET_EMAIL_REPLY_TO=support@replies.example.com

# Optional overrides for the default Laravel mailer and its From address
ANSLET_TICKET_EMAIL_MAILER=cloudflare
ANSLET_TICKET_EMAIL_FROM=help@example.com

# Required for the Worker or webhook only
ANSLET_TICKET_EMAIL_WEBHOOK_SECRET=<your-generated-secret>
```

- Set `APP_URL` to the public HTTPS address for ticket links. Preserve `APP_KEY` across deployments. Keep each environment's keys, webhook secret and incoming address separate.
- Choose an address that accepts plus addressing. Use up to 11 letters, numbers, dots, hyphens or underscores before the @ sign to leave room for a ticket ID and signature. Omit any tag from this setting. Configure the receiving service to preserve the full envelope recipient, including the tag.
- If using HTTP, generate a fresh secret with `openssl rand -hex 32` and store the resulting string as text on both sides. A missing or short secret disables HTTP delivery. Omit the variable when using only PHP.
- Refresh cached configuration after changes. Keep Laravel’s scheduler and queue workers running. Use a background queue in production. The sync driver runs mail delivery in the request. On [Laravel Cloud](https://laravel.com/cloud/docs/queues), configure environment variables and a managed queue or worker for the default Laravel queue and deploy. Inbound webhooks reach the same application.
- Check that the active guard uses an Eloquent user model and that `anslet.authors.email_column` points to the customer's current address (default `email`). Ensure addresses belong to their users. Anslet checks `MustVerifyEmail` when implemented. Host-defined gates must work for the supplied user in background jobs and signed-out requests.
- In **Add section** or **Section settings**, select **Support tickets**, enable **Customer emails and replies** and enter the service level message in the editor. The option appears when the master switch is on and the reply address is configured. Turning off the master switch stops both directions across all sections, preserving their settings.

## Customer experience

The original poster receives an acknowledgement with your message, assignment and reassignment notices, agent replies with the response, and the one-day inactivity warning. Returning a ticket to the Inbox sends no assignment email. Agents never receive these emails. New tickets start in Anslet. Email can only reply to an existing ticket.

Each email includes a ticket link and a signed `Reply-To` scoped to its ticket and customer. A change to the poster's email, Laravel key or configured reply address invalidates previous reply addresses. The current poster must still have posting access. Losing access or becoming an agent suppresses mail in both directions.

Reply above the line from the account's address. Anslet prefers plain text and extracts text from HTML if needed. It removes common quoted blocks and ignores attachments. Quoting conventions vary between email clients. Replies must contain visible text and fit the 5,000-character ticket limit. For longer messages or delivery problems, use the ticket link.

A reply resets inactivity, clears the warning and marks the conversation unread for other participants. **Replying to a closed ticket reopens it and returns the full conversation to every agent's Inbox.** An automated reply or repeat delivery cannot reopen it.

## Incoming message format

Both the webhook and PHP service take the following fields. This example uses an illustrative address. Deliver the actual envelope address from a notification when testing.

```json
{
    "message_id": "<unique-id@example.org>",
    "from": "customer@example.org",
    "to": "support+42-9a57058a06874bdde339b82562bb4cd1@replies.example.com",
    "sender_verified": true,
    "automated": false,
    "subject": "Re: [Ticket #42] Billing",
    "text": "The invoice looks correct now. Thanks!",
    "html": null
}
```

| Field | Required behaviour |
| --- | --- |
| `message_id` | Stable, nonempty string up to 512 characters. Reuse it across retries. The same ID is accepted only once per ticket. |
| `from` | Single authenticated author address without a display name. Match the original poster. |
| `to` | Original SMTP envelope recipient. Preserve the entire tag. The subject and visible To header cannot identify the ticket reliably. |
| `sender_verified` | Boolean true only after a trusted receiver verifies the author, for example using an aligned DMARC pass from your receiving MX. |
| `automated` | Boolean false only for human mail. Discard bounces, auto-replies, mail loops and list traffic at the receiving service. |
| `subject` | Optional, up to 998 characters. Used to detect common automatic replies. |
| `text`, `html` | At least one decoded UTF-8 body. Each part may contain at most 131,072 characters. Strip attachments before delivery. |

Treat the receiving adapter as privileged. Verify its provider's webhook signature and sender authentication before setting these flags. Never copy verification flags from an unauthenticated request or trust authentication headers supplied by the sender. A valid Anslet webhook signature identifies the adapter. The adapter is responsible for its mail checks.

## Signed webhook

POST JSON to the HTTPS URL for `route('anslet.tickets.inbound')`. Its default path is `/anslet/api/tickets/inbound`. Changing `anslet.base_url` changes the prefix. No browser session or CSRF token is needed. Require HTTPS at the edge and limit request bodies to 256 KiB.

Sign the decimal Unix timestamp in seconds, one literal dot and the **exact JSON bytes** with HMAC-SHA256. Send the lowercase hexadecimal result. Use a fresh timestamp and signature for each retry. The receiver allows five minutes of clock skew.

```php
use Illuminate\Support\Facades\Http;

// $mail contains only the verified fields described above.
$body = json_encode($mail, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
$timestamp = (string) time();
$signature = hash_hmac('sha256', $timestamp.'.'.$body, $sharedSecret);

$response = Http::withoutRedirecting()
    ->withHeaders([
        'X-Anslet-Timestamp' => $timestamp,
        'X-Anslet-Signature' => $signature,
    ])
    ->withBody($body, 'application/json')
    ->post($webhookUrl);
```

| Status | Handling |
| --- | --- |
| 204 | Accepted, including duplicate delivery. Stop retrying. |
| 401 | Check the secret, time and exact body bytes. |
| 404 | Verify the route, infrastructure switch, reply address and a secret at least 32 bytes long. |
| 413 | Reduce the body size. |
| 422 | Invalid content, sender, address, section or permissions. Direct the customer to the dashboard. The response omits private ticket details. |
| 429, 5xx or timeout | Retry with backoff and the same message ID. |

If your provider has a fixed JSON format or signature scheme, receive its event in your adapter and map it to these fields. A service capable of making only an unsigned POST needs an adapter.

## PHP service

Use this entry point inside a trusted host-side mail handler after verifying the sender and decoding the email. It needs no webhook secret or HTTP request.

```php
use Anslet\TicketEmail\ReceiveTicketReply;

$accepted = app(ReceiveTicketReply::class)->handle([
    'message_id' => $messageId,
    'from' => $verifiedAuthor,
    'to' => $envelopeRecipient,
    'sender_verified' => $senderVerified,
    'automated' => $isAutomated,
    'subject' => $subject,
    'text' => $plainText,
    'html' => $html,
]);
```

A result of `true` means the message was posted or already processed. A result of `false` means it was rejected. Retry transient infrastructure exceptions with the same message ID. Keep payloads, secrets and tagged addresses out of logs.

## Check the installation

Create a ticket as a test customer, claim it as an agent and reply. Inspect the customer's receipt, assignment and response emails. Reply above the line, then replay that delivery. Check for a single message and an unread ticket for the agent. Close the ticket and retry the old delivery before sending a fresh reply. Only the fresh reply should reopen it. Finally, disable email on that section and verify that neither direction works there.
