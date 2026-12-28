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

        DB::afterCommit(function () use ($channels, $kind, $entry) {
            // A provider outage must never turn a committed send into an apparent failure.
            rescue(fn () => Broadcast::connection()->broadcast($channels, 'anslet.changed', ['kind' => $kind, 'entry' => $entry]));
        });
    }
}
