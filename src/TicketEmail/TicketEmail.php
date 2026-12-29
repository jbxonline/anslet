<?php

namespace Anslet\TicketEmail;

use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Anslet\Roles\RoleUsers;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;

final class TicketEmail
{
    public const string MARKER = '--- Reply above this line ---';

    public const int MIN_WEBHOOK_SECRET_LENGTH = 32;

    public static function available(): bool
    {
        $address = config('anslet.ticket_email.reply_to');
        $from = config('anslet.ticket_email.from');

        // Leave room for +, a 19-digit ticket ID, a hyphen and a 128-bit authenticator.
        return config('anslet.ticket_email.enabled') === true && filled(config('app.key'))
            && is_string($address) && filter_var($address, FILTER_VALIDATE_EMAIL)
            && preg_match('/^[a-z0-9._-]{1,11}@/i', $address) && strlen($address) <= 201
            && ($from === null || filter_var($from, FILTER_VALIDATE_EMAIL));
    }

    /** Only the current, eligible poster can send or receive private ticket mail. */
    public static function customer(Section $section, Ticket $ticket): ?string
    {
        if (! self::available() || ! $section->ticketSettings?->email_enabled || $section->id !== $ticket->section_id) {
            return null;
        }

        $model = new (RoleUsers::model());
        if (! $model instanceof Authenticatable || ! $model instanceof Model) {
            return null;
        }
        $user = $model->newQuery()->where($model->getAuthIdentifierName(), $ticket->poster_id)->first();
        if (! $user instanceof Authenticatable || (string) $user->getAuthIdentifier() !== $ticket->poster_id
            || ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail())
            || ! EnsureCanViewSection::isTicketPoster($section, $user)) {
            return null;
        }

        $email = data_get($user, config('anslet.authors.email_column'));

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public static function replyAddress(Ticket $ticket, string $email): string
    {
        [$local, $domain] = explode('@', config('anslet.ticket_email.reply_to'));
        $data = serialize(['anslet.ticket.reply', $ticket->section_id, $ticket->id, $ticket->poster_id, strtolower($email)]);
        $signature = substr(hash_hmac('sha256', $data, config('app.key')), 0, 32);

        return strtolower("$local+$ticket->id-$signature@$domain");
    }
}
