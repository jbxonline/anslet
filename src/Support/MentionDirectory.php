<?php

namespace Anslet\Support;

use Anslet\Models\Section;
use Illuminate\Support\Str;

final class MentionDirectory
{
    /** @return list<array{name: string, handle: string}> */
    public static function suggestions(Section $section, string $query): array
    {
        $results = [];
        foreach (MemberDirectory::matches($section, $query) as $profile) {
            $results[] = ['name' => $profile->label(), 'handle' => $profile->handle];
            if (count($results) === 8) {
                break;
            }
        }

        return $results;
    }

    /** @return list<string> */
    public static function recipients(Section $section, array $handles): array
    {
        $handles = array_unique(array_map(Str::lower(...), $handles));
        $recipients = [];
        foreach (MemberDirectory::matches($section, '', $handles) as $id => $profile) {
            // Never guess which account owns a duplicate host handle.
            $key = Str::lower($profile->handle);
            $recipients[$key] = array_key_exists($key, $recipients) ? null : $id;
        }

        return array_values(array_filter($recipients, fn ($id) => $id !== null));
    }
}
