<?php

namespace Anslet\Support;

use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\ProfileRecord;
use Anslet\Models\Section;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class MentionDirectory
{
    /** @return list<array{name: string, handle: string}> */
    public static function suggestions(Section $section, string $query): array
    {
        $results = [];
        foreach (self::matches($section, $query) as $profile) {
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
        foreach (self::matches($section, '', $handles) as $id => $profile) {
            // Never guess which account owns a duplicate host handle.
            $key = Str::lower($profile->handle);
            $recipients[$key] = array_key_exists($key, $recipients) ? null : $id;
        }

        return array_values(array_filter($recipients, fn ($id) => $id !== null));
    }

    /** @return Generator<string, Profile> */
    private static function matches(Section $section, string $query, ?array $handles = null): Generator
    {
        $viewer = auth()->user();
        $local = Profile::usesAnslet();
        if (! $local && ! $viewer instanceof Model) {
            return;
        }

        $source = $local ? new ProfileRecord : $viewer;
        $rows = self::candidates($source, $query, $handles);
        foreach ($rows->lazyById(100)->chunk(100) as $batch) {
            $records = $batch->collect();
            if ($local) {
                $profiles = $records->keyBy('user_id')->map(Profile::fromRecord(...));
                $users = self::accounts($profiles->keys());
            } else {
                $users = $records->keyBy(fn ($user) => $user->getAuthIdentifier());
            }

            $users->forget($viewer->getAuthIdentifier());
            foreach (EnsureCanViewSection::audience($section, $users) as $id => $user) {
                $profile = $local ? $profiles->get($id) : Profile::forUser($user);
                if (! $profile?->canInteract() || ! preg_match('/^'.MentionText::HANDLE.'$/uD', $profile->handle ?? '')) {
                    continue;
                }
                if ($handles !== null && ! in_array(Str::lower($profile->handle), $handles, true)) {
                    continue;
                }
                if ($query !== '' && ! Str::contains($profile->handle, $query, true) && ! Str::contains($profile->label(), $query, true)) {
                    continue;
                }

                yield (string) $id => $profile;
            }
        }
    }

    private static function accounts(Collection $ids): Collection
    {
        $viewer = auth()->user();
        if (! $viewer instanceof Model) {
            return $ids->map(fn ($id) => auth()->getProvider()->retrieveById($id))
                ->filter()->keyBy(fn ($user) => $user->getAuthIdentifier());
        }

        $key = $viewer->getAuthIdentifierName();

        return $viewer->newQuery()->whereIn($key, $ids)->get()->keyBy($key);
    }

    private static function candidates(Model $source, string $query, ?array $handles): Builder
    {
        $local = $source instanceof ProfileRecord;
        $rows = $source->newQuery();
        $handle = $local ? 'handle' : config('anslet.profile.host.handle');
        $name = $local ? 'display_name' : config('anslet.profile.host.display_name');
        // Accessors and related fields must be evaluated through the same profile mapping as messages.
        $column = fn ($key) => $local || (array_key_exists($key, $source->getAttributes())
            && ! $source->hasAnyGetMutator($key) && ! $source->hasCast($key));
        if (! $column($handle)) {
            return $rows;
        }

        $rows->whereNotNull($handle);
        if ($handles !== null && $local) {
            return $rows->whereIn($handle, $handles);
        }
        if ($handles !== null) {
            // The host can keep the leading @ and original case in storage.
            $field = $rows->getQuery()->getGrammar()->wrap($handle);
            $prefixed = array_map(fn ($key) => '@'.$key, $handles);

            return $rows->whereIn($rows->raw("lower(trim($field))"), [...$handles, ...$prefixed]);
        }
        if ($query !== '' && $column($name)) {
            $rows->where(fn ($match) => $match->whereLike($handle, "%$query%")->orWhereLike($name, "%$query%"));
        }

        return $rows;
    }
}
