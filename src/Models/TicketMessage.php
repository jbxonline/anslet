<?php

namespace Anslet\Models;

use Anslet\Support\MessageMarkdown;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use League\CommonMark\Exception\CommonMarkException;

/**
 * @property int $id
 * @property int $ticket_id
 * @property string $body
 * @property string|null $user_id
 * @property Carbon $created_at
 */
class TicketMessage extends Model
{
    public const int MAX_LENGTH = 5000;

    protected $table = 'anslet_ticket_messages';

    protected $fillable = ['user_id', 'body', 'email_message_hash'];

    /** @throws CommonMarkException */
    public static function hasContent(string $body): bool
    {
        return (bool) preg_match('/[^\s\p{Z}\p{Cf}]/u', (new MessageMarkdown)->plainText($body));
    }

    public static function bodyRules(string $emptyMessage = 'Enter a message.'): array
    {
        return ['bail', 'required', 'string', 'max:'.self::MAX_LENGTH, /** @throws CommonMarkException */ static function ($attribute, $value, $fail) use ($emptyMessage) {
            if (! self::hasContent($value)) {
                $fail($emptyMessage);
            }
        }];
    }
}
