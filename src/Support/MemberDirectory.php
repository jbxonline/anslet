<?php

namespace Anslet\Support;

use Anslet\Enums\SectionType;
use Anslet\Http\Middleware\EnsureCanViewSection;
use Anslet\Models\DirectMessage;
use Anslet\Models\ProfileRecord;
use Anslet\Models\Section;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class MemberDirectory
{
    public static function recipient(Section $section, string $member): ?Profile
    {
        if (strlen($member) > 255 || (is_int(auth()->id()) && ! ctype_digit($member))) {
            return null;
        }

        return self::profiles($section, collect([$member]))[$member] ?? null;
    }

    /** @return array{people: Collection, counts: Collection, query: string} */
    public static function contacts(Section $section, string $query = ''): array
    {
        if ($query !== '') {
            $people = collect();
            foreach (self::matches($section, $query) as $id => $profile) {
                $people->put($id, $profile);
                if ($people->count() === 12) {
                    break;
                }
            }

            return ['people' => $people, 'counts' => collect(), 'query' => $query];
        }

        $counts = DirectMessage::recent($section);
        $profiles = self::profiles($section, $counts->keys());
        $counts = $counts->intersectByKeys($profiles);
        $people = $counts->map(fn ($count, $id) => $profiles->get($id));

        return compact('people', 'counts', 'query');
    }

    /** @return Collection<int|string, Profile> */
    public static function profiles(Section $section, Collection $ids): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        $accounts = self::accounts($ids);
        $records = Profile::usesAnslet() ? ProfileRecord::whereIn('user_id', $ids)->get()->keyBy('user_id') : null;

        return self::eligible($section, $accounts, $records);
    }

    /** @return Collection<int|string, Profile> */
    private static function eligible(Section $section, Collection $accounts, ?Collection $records): Collection
    {
        $accounts->forget([auth()->id()]);
        $profiles = collect();
        foreach (EnsureCanViewSection::audience($section, $accounts) as $id => $user) {
            if ($records === null) {
                $profile = Profile::forUser($user);
            } else {
                $record = $records[$id] ?? null;
                if (! $record) {
                    continue;
                }
                $avatar = $section->type === SectionType::DirectMessages && $record->avatar_path
                    ? route('anslet.direct.avatar', [$section, $id]) : null;
                $profile = Profile::fromRecord($record, $avatar);
            }
            if ($section->type === SectionType::DirectMessages ? $profile->canDirectMessage() : $profile->canInteract()) {
                $profiles->put($id, $profile);
            }
        }

        return $profiles;
    }

    /** @return Generator<string, Profile> */
    public static function matches(Section $section, string $query, ?array $handles = null): Generator
    {
        $viewer = auth()->user();
        $local = Profile::usesAnslet();
        if (! $local && ! $viewer instanceof Model) {
            return;
        }

        $source = $local ? new ProfileRecord : $viewer;
        $mentions = $section->type !== SectionType::DirectMessages;
        $rows = self::candidates($source, $query, $handles, $mentions);
        foreach ($rows->lazyById(100)->chunk(100) as $batch) {
            $records = $local ? $batch->collect()->keyBy('user_id') : null;
            $users = $local ? self::accounts($records->keys()) : $batch->collect()->keyBy(fn ($user) => $user->getAuthIdentifier());

            foreach (self::eligible($section, $users, $records) as $id => $profile) {
                if ($mentions && ! preg_match('/^'.MentionText::HANDLE.'$/uD', $profile->handle ?? '')) {
                    continue;
                }
                if ($handles !== null && ! in_array(Str::lower($profile->handle), $handles, true)) {
                    continue;
                }
                if ($query !== '' && ! Str::contains($profile->handle ?? '', $query, true) && ! Str::contains($profile->label(), $query, true)) {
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

    private static function candidates(Model $source, string $query, ?array $handles, bool $mentions): Builder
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

        if ($mentions) {
            $rows->whereNotNull($handle);
        }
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
