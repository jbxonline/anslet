<?php

namespace Anslet\Models;

use Anslet\Support\DesktopAlerts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $section_id
 * @property string $user_id
 * @property string $recipient_id
 * @property ?int $parent_id
 * @property string $body
 */
class DirectMessage extends Model
{
    protected $table = 'anslet_direct_messages';

    protected $fillable = ['user_id', 'recipient_id', 'body', 'parent_id'];

    protected static function booted(): void
    {
        static::created(fn (self $message) => DesktopAlerts::send($message->section_id, 'direct',
            $message->id, [$message->recipient_id], $message->user_id));
    }

    /** @return HasMany<self, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<self, Section> */
    public static function timeline(Section $section, string $member, ?int $parent): HasMany
    {
        $query = self::conversation($section, $member)->where('parent_id', $parent);
        if ($parent === null) {
            $query->withCount(['replies', 'replies as unread_replies' => fn ($replies) => $replies
                ->where('recipient_id', (string) auth()->id())->whereNull('read_at')]);
        }

        return $query;
    }

    /**
     * The authenticated account is always one side of the pair, including for admins.
     *
     * @return HasMany<self, Section>
     */
    public static function conversation(Section $section, string $member): HasMany
    {
        $me = (string) auth()->id();

        return $section->directMessages()->where(fn ($pair) => $pair
            ->where(fn ($sent) => $sent->where('user_id', $me)->where('recipient_id', $member))
            ->orWhere(fn ($received) => $received->where('user_id', $member)->where('recipient_id', $me)));
    }

    /** @return Collection<int|string, int> Unread counts keyed by contact, most recent first. */
    public static function recent(Section $section): Collection
    {
        $me = (string) auth()->id();
        $days = $section->directMessageSettings?->recent_days ?? DirectMessageSettings::DEFAULT_DAYS;

        return $section->directMessages()
            ->where(fn ($query) => $query->where('user_id', $me)->orWhere('recipient_id', $me))
            ->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('case when user_id = ? then recipient_id else user_id end as contact', [$me])
            ->selectRaw('sum(case when recipient_id = ? and read_at is null then 1 else 0 end) as unread', [$me])
            ->groupBy('contact')->orderByRaw('max(id) desc')
            ->toBase()->pluck('unread', 'contact');
    }
}
