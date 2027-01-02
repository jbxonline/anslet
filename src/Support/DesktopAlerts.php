<?php

namespace Anslet\Support;

use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\ChatMessage;
use Anslet\Models\DesktopDevice;
use Anslet\Models\ForumMessage;
use Anslet\Models\ForumReader;
use Anslet\Models\Section;
use Anslet\Models\Ticket;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DesktopAlerts
{
    public static function channel(string $user): string
    {
        return 'anslet.desktop.'.substr(hash_hmac('sha256', 'desktop:'.$user, config('app.key')), 0, 48);
    }

    public static function conversation(Section $section, ChatMessage|ForumMessage $message, array $mentioned): void
    {
        if (! config('anslet.desktop.enabled')) {
            return;
        }

        $chat = $message instanceof ChatMessage;
        if ($mentioned) {
            self::send($section->id, $chat ? 'chat_mention' : 'forum_mention', $message->id, $mentioned, $message->user_id);
        }
        if (! $chat) {
            $followers = ForumReader::query()->where('topic_id', $message->topic_id)->where('is_subscribed', true)
                ->whereNotIn('user_id', $mentioned)->select('user_id');
            self::send($section->id, 'following', $message->id, $followers, $message->user_id);
        }
    }

    public static function reply(Ticket $ticket, int $id, string $author): void
    {
        // A poster can also reply before an agent takes the shared ticket.
        $to = $author === $ticket->poster_id ? $ticket->assignee_id : $ticket->poster_id;
        self::send($ticket->section_id, 'reply', $id, $to === null ? null : [$to], $author);
    }

    /** Null recipients means the current audience of a system post or unassigned ticket. */
    public static function send(int $section, string $kind, int $source, array|Builder|null $recipients, ?string $actor = null): void
    {
        if (! config('anslet.desktop.enabled')) {
            return;
        }

        // Provider outages must never fail a committed message.
        DB::afterCommit(fn () => rescue(fn () => self::deliver($section, $kind, $source, $recipients, $actor)));
    }

    /** @throws LockTimeoutException */
    private static function deliver(int $section, string $kind, int $source, array|Builder|null $recipients, ?string $actor): void
    {
        $devices = DesktopDevice::query()->select('user_id')->distinct()->orderBy('user_id');
        if ($recipients !== null) {
            $devices->whereIn('user_id', $recipients);
        }
        if ($actor !== null) {
            $devices->where('user_id', '!=', $actor);
        }

        $event = compact('section', 'kind', 'source') + ['id' => (string) Str::uuid(), 'time' => now()->timestamp];
        $scope = null;
        $live = Realtime::options();
        foreach ($devices->lazy(100)->chunk(100) as $batch) {
            $users = $batch->pluck('user_id')->collect();
            if ($recipients === null) {
                $scope ??= Section::query()->findOrFail($section);
                $users = $kind === 'reply'
                    ? TicketAssignments::eligibleIds($scope, $users)
                    : self::audience($scope, $users);
            }

            $channels = [];
            foreach ($users as $user) {
                $name = self::channel($user);
                Cache::lock($name.'.lock', 5)->block(2, function () use ($name, $event) {
                    $cutoff = now()->subHour()->timestamp;
                    $events = array_filter(Cache::get($name, []), fn ($item) => $item['time'] >= $cutoff);
                    $events[] = $event;
                    Cache::put($name, array_slice($events, -50), now()->addHour());
                });
                $channels[] = new PrivateChannel($name);
            }
            if ($channels && $live) {
                rescue(fn () => Broadcast::connection()->broadcast($channels, 'anslet.changed', ['kind' => 'desktop']));
            }
        }
    }

    private static function audience(Section $section, Collection $ids): Collection
    {
        $provider = auth()->getProvider();
        if ($provider instanceof EloquentUserProvider) {
            $model = $provider->createModel();
            $accounts = $model->newQuery()->whereIn($model->getAuthIdentifierName(), $ids)->get();
        } else {
            $accounts = $ids->map(fn ($id) => $provider->retrieveById($id))->filter();
        }

        return EnsureCanViewSection::audience($section, $accounts)
            ->map(fn ($account) => (string) $account->getAuthIdentifier());
    }

    /** Cache only short-lived pointers. Each device owns its own cursor and never consumes another device's alerts. */
    public static function poll(string $user, string $after, bool $previews): array
    {
        $name = self::channel($user);
        $events = Cache::get($name, []);
        $cursor = last($events)['id'] ?? 'start';
        $items = [];
        if ($after !== '' && $after !== $cursor && $events) {
            $index = array_search($after, array_column($events, 'id'), true);
            $inbox = new DesktopInbox($user, $previews);
            $cutoff = now()->subHour()->timestamp;
            foreach (array_slice($events, $index === false ? 0 : $index + 1) as $event) {
                if ($event['time'] >= $cutoff && ($item = $inbox->resolve($event))) {
                    $items[] = ['id' => $event['id']] + $item;
                }
            }
        }

        return [
            'cursor' => $cursor,
            'items' => $items,
            'live' => ($options = Realtime::options()) ? [
                'connection' => $options, 'channel' => 'private-'.$name, 'csrf' => csrf_token(),
            ] : null,
        ];
    }
}
