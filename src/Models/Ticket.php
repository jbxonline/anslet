<?php

namespace Anslet\Models;

use Anslet\Enums\TicketRole;
use Anslet\Support\DesktopAlerts;
use Anslet\TicketEmail\Notice;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * @property int $id
 * @property string $title
 * @property int $section_id
 * @property string $poster_id
 * @property ?string $assignee_id
 * @property int $last_message_id
 * @property Carbon $last_activity_at
 * @property ?Carbon $warned_at
 * @property ?Carbon $closed_at
 */
class Ticket extends Model
{
    protected $table = 'anslet_tickets';

    protected $fillable = ['title', 'poster_id', 'last_activity_at'];

    protected static function booted(): void
    {
        static::updated(function (self $ticket) {
            if ($ticket->wasChanged('assignee_id') && $ticket->assignee_id !== null) {
                DesktopAlerts::send($ticket->section_id, 'assignment', $ticket->id, [$ticket->assignee_id], auth()->id());
            }
        });
    }

    protected function casts(): array
    {
        return ['poster_id' => 'string', 'last_activity_at' => 'datetime', 'warned_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return HasMany<TicketMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class);
    }

    /** @return HasMany<TicketReader, $this> */
    public function readers(): HasMany
    {
        return $this->hasMany(TicketReader::class);
    }

    /**
     * Apply the same ownership rule to lists, counts, direct links and locked writes.
     *
     * @return Builder<self>
     */
    public static function visibleTo(Section $section, TicketRole $role, string $userId): Builder
    {
        $tickets = self::query()->where('section_id', $section->id);

        return match ($role) {
            TicketRole::Poster => $tickets->where('poster_id', $userId),
            TicketRole::Agent => $tickets->where(fn ($query) => $query->where('assignee_id', $userId)
                ->orWhere(fn ($inbox) => $inbox->whereNull('assignee_id')->whereNull('closed_at'))),
            TicketRole::Admin => $tickets,
        };
    }

    /** @return Builder<self> */
    public static function inBox(Section $section, TicketRole $role, string $userId, string $box): Builder
    {
        $tickets = self::visibleTo($section, $role, $userId);
        if ($box === 'closed') {
            return $tickets->whereNotNull('closed_at');
        }

        $tickets->whereNull('closed_at');

        return match ($box) {
            'inbox' => $tickets->whereNull('assignee_id'),
            'assigned' => $tickets->whereNotNull('assignee_id'),
            'mine' => $role === TicketRole::Poster ? $tickets : $tickets->where('assignee_id', $userId),
        };
    }

    public function boxFor(TicketRole $role, string $userId): string
    {
        return match (true) {
            $this->closed_at !== null => 'closed',
            $role === TicketRole::Poster, $this->assignee_id === $userId => 'mine',
            $this->assignee_id === null => 'inbox',
            default => 'assigned',
        };
    }

    public function canParticipate(TicketRole $role, string $userId): bool
    {
        return $role === TicketRole::Poster ? $this->poster_id === $userId : $this->assignee_id === $userId;
    }

    /** The caller must lock the section and visible ticket first. */
    public function reply(Section $section, TicketRole $role, string $userId, mixed $message): void
    {
        abort_if($this->closed_at !== null, 409);
        abort_unless($this->canParticipate($role, $userId), 403);
        Validator::validate(['message' => $message], ['message' => TicketMessage::bodyRules()]);
        $this->appendMessage($message, $userId);
        if ($role !== TicketRole::Poster) {
            Notice::Reply->queue($this, $section->ticketSettings);
        }
    }

    public static function readBy(string $userId): Closure
    {
        return fn ($readers) => $readers->where('user_id', $userId)
            ->whereColumn('last_read_message_id', '>=', 'anslet_tickets.last_message_id');
    }

    /** Count unread open tickets in the shared inbox and the viewer's own list. */
    public static function unread(Section $section, TicketRole $role, string $userId): array
    {
        $query = self::visibleTo($section, $role, $userId)->whereNull('closed_at')
            ->whereDoesntHave('readers', self::readBy($userId));
        if ($role === TicketRole::Poster) {
            return ['mine' => $query->count()];
        }
        $counts = $query->where(fn ($tickets) => $tickets->whereNull('assignee_id')->orWhere('assignee_id', $userId))
            ->toBase()->selectRaw('count(*) as total, count(assignee_id) as assigned')->first();

        return ['inbox' => $counts->total - $counts->assigned, 'mine' => $counts->assigned];
    }

    public function markRead(string $userId, int $messageId): void
    {
        $readers = $this->readers();
        /** @var TicketReader $reader */
        $reader = $readers->firstOrCreate(['user_id' => $userId], ['last_read_message_id' => $messageId]);

        // An older page or a slower request must never undo a later read.
        if ($reader->last_read_message_id < $messageId) {
            TicketReader::query()->whereKey($reader->id)->where('last_read_message_id', '<', $messageId)
                ->update(['last_read_message_id' => $messageId]);
        }
    }

    public function recordActivity(): void
    {
        $this->last_activity_at = now();
        $this->warned_at = null;
    }

    /** Move a locked, open ticket and flag the conversation for its new owner or inbox. */
    public function transferTo(?string $agentId): void
    {
        $this->assignee_id = $agentId;
        $this->recordActivity();
        $this->save();

        $readers = $this->readers()->where('user_id', '!=', $this->poster_id);
        if ($agentId !== null) {
            $readers->where('user_id', $agentId);
        }
        $readers->delete();
    }

    /** The caller must verify the poster and lock the closed ticket. */
    public function reopen(): void
    {
        $this->closed_at = null;
        $this->assignee_id = null;
        $this->recordActivity();
        $this->appendMessage('The original poster reopened this ticket.');
        $this->markRead($this->poster_id, $this->last_message_id);
    }

    /** A null author identifies a system message, which cannot extend the inactivity deadline. */
    public function appendMessage(string $body, ?string $userId = null, ?string $emailHash = null): void
    {
        if ($userId !== null) {
            $this->recordActivity();
        }
        $reply = $this->last_message_id !== null;
        $message = new TicketMessage(['user_id' => $userId, 'body' => $body, 'email_message_hash' => $emailHash]);
        $this->messages()->save($message);
        $this->last_message_id = $message->id;
        $this->save();
        if ($userId !== null) {
            $this->markRead($userId, $message->id);
            if ($reply) {
                DesktopAlerts::reply($this, $message->id, $userId);
            }
        }
    }
}
