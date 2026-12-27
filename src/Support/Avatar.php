<?php

namespace Anslet\Support;

use Illuminate\Contracts\Auth\Authenticatable;

final class Avatar
{
    public static function forUser(Authenticatable $user): ?string
    {
        $url = $user->avatar_url ?? $user->profile_photo_url ?? $user->avatar ?? null;

        // Some hosts expose the signed-in user's photo through a public method.
        if (! $url && in_array('avatarUrl', get_class_methods($user), true)) {
            $url = call_user_func([$user, 'avatarUrl']);
        }

        return self::url($url);
    }

    public static function url(mixed $value): ?string
    {
        return is_string($value) && preg_match('~^(?:https?://|/(?!/)|data:image/(?:png|jpeg|gif|webp);base64,)~i', $value)
            ? $value : null;
    }
}
