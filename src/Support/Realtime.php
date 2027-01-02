<?php

namespace Anslet\Support;

use Composer\InstalledVersions;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Pusher\Pusher;

final class Realtime
{
    /** Only public Echo options may cross the boundary into Blade. */
    public static function options(): ?array
    {
        if (! config('anslet.realtime.enabled')) {
            return null;
        }

        $config = config('broadcasting.connections.'.config('broadcasting.default'));
        $driver = $config['driver'] ?? null;
        $key = $config['key'] ?? '';
        $options = $config['options'] ?? [];

        if ($driver === 'ably' && str_contains($key, ':')
            && (InstalledVersions::isInstalled('ably/pubsub-server') || InstalledVersions::isInstalled('ably/ably-php'))) {
            return [
                'broadcaster' => 'ably',
                'key' => explode(':', $key, 2)[0],
                'wsHost' => 'realtime-pusher.ably.io',
                'forceTLS' => true,
            ];
        }

        if (! in_array($driver, ['reverb', 'pusher'], true) || ! class_exists(Pusher::class)
            || blank($key) || blank($config['secret'] ?? null) || blank($config['app_id'] ?? null)) {
            return null;
        }

        if ($driver === 'pusher') {
            return ['broadcaster' => 'pusher', 'key' => $key, 'cluster' => $options['cluster'] ?? 'mt1', 'forceTLS' => true];
        }

        if (blank($options['host'] ?? null)) {
            return null;
        }

        $tls = ($options['scheme'] ?? 'https') === 'https';
        $port = (int) ($options['port'] ?? ($tls ? 443 : 80));

        return [
            'broadcaster' => 'reverb', 'key' => $key,
            'wsHost' => $options['host'], 'wsPort' => $port, 'wssPort' => $port, 'forceTLS' => $tls,
        ];
    }

    public static function member(Authenticatable $user, Profile $profile, int $sectionId): array
    {
        return [
            'id' => hash_hmac('sha256', "anslet.member.$sectionId.".$user->getAuthIdentifier(), config('app.key')),
            'name' => mb_substr($profile->label(), 0, 80),
        ];
    }

    /** A conversation is scoped to two accounts. An inbox belongs to just one. */
    public static function direct(int $sectionId, string $user, ?string $peer = null): string
    {
        $members = $peer === null ? [$user] : [$user, $peer];
        sort($members, SORT_STRING);
        $prefix = 'anslet.'.($peer === null ? 'inbox' : 'direct').'.'.$sectionId.'.';

        return $prefix.substr(hash_hmac('sha256', $prefix.serialize($members), config('app.key')), 0, 48);
    }

    public static function directChanged(int $sectionId, string $user, ?string $peer, string $kind, ?int $entry = null): void
    {
        if (! self::options()) {
            return;
        }

        $channels = [new PrivateChannel(self::direct($sectionId, $user, $peer))];
        if ($peer !== null && $kind !== 'reaction') {
            $channels[] = new PrivateChannel(self::direct($sectionId, $user));
            $channels[] = new PrivateChannel(self::direct($sectionId, $peer));
        }
        self::signal($channels, $kind, $entry);
    }

    /** Signal a change. Each subscriber reads the actual content with their own permissions. */
    public static function changed(int $sectionId, string $kind, ?int $entry = null): void
    {
        if (! self::options()) {
            return;
        }

        $channels = [new PrivateChannel("anslet.channel.$sectionId")];
        if ($kind === 'post') {
            $channels[] = new PrivateChannel("anslet.unread.$sectionId");
        }
        self::signal($channels, $kind, $entry);
    }

    private static function signal(array $channels, string $kind, ?int $entry): void
    {
        DB::afterCommit(function () use ($channels, $kind, $entry) {
            // A provider outage must never turn a committed send into an apparent failure.
            rescue(fn () => Broadcast::connection()->broadcast($channels, 'anslet.changed', ['kind' => $kind, 'entry' => $entry]));
        });
    }
}
