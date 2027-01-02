<?php

namespace Anslet\Support;

use Anslet\Models\DesktopDevice;
use Anslet\Models\ProfileRecord;
use Anslet\Models\Section;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use LogicException;

final readonly class Profile
{
    private function __construct(
        public ?string $displayName,
        public ?string $handle,
        public ?string $avatar,
    ) {}

    public static function usesAnslet(): bool
    {
        return match (config('anslet.profile.driver')) {
            'anslet' => true,
            'host' => false,
            default => throw new LogicException('Set anslet.profile.driver to host or anslet.'),
        };
    }

    public static function forUser(Authenticatable $user): self
    {
        if (self::usesAnslet()) {
            $record = ProfileRecord::query()->find((string) $user->getAuthIdentifier());

            return new self(
                $record?->display_name,
                $record?->handle,
                $record?->avatar_path ? route('anslet.profile.avatar') : null,
            );
        }

        $fields = config('anslet.profile.host');
        $name = data_get($user, $fields['display_name']);
        $handle = data_get($user, $fields['handle']);
        $avatar = $fields['avatar'] ? Avatar::url(data_get($user, $fields['avatar'])) : Avatar::forUser($user);

        // A desktop connection cannot open the host's browser-only account routes.
        if ($avatar && request()->attributes->has(DesktopDevice::class)
            && $user->getAuthIdentifier() === auth()->id() && Route::has('anslet.desktop.avatar')) {
            $avatar = route('anslet.desktop.avatar');
        }

        return new self(
            is_string($name) ? trim($name) : null,
            is_string($handle) ? trim(ltrim(trim($handle), '@')) : null,
            $avatar,
        );
    }

    public static function fromRecord(ProfileRecord $record, ?string $avatar = null): self
    {
        return new self($record->display_name, $record->handle, $avatar);
    }

    /** @return Collection<int|string, self> */
    public static function participants(Collection $ids, ?Authenticatable $viewer): Collection
    {
        if ($ids->isEmpty()) {
            return collect();
        }

        $ids = $ids->unique();
        if (self::usesAnslet()) {
            return ProfileRecord::whereIn('user_id', $ids)->get()->keyBy('user_id')
                ->map(fn ($record) => self::fromRecord($record));
        }

        if (! $viewer) {
            $provider = auth()->getProvider();
            if (! $provider instanceof EloquentUserProvider) {
                return collect();
            }
            $viewer = $provider->createModel();
        } elseif (! $viewer instanceof Model || ! $viewer->exists) {
            return collect([$viewer->getAuthIdentifier() => self::forUser($viewer)]);
        }

        return $viewer->newQuery()->whereIn($viewer->getAuthIdentifierName(), $ids)->get()
            ->keyBy(fn ($user) => $user->getAuthIdentifier())->map(self::forUser(...));
    }

    public static function editUrl(?Section $section = null): string
    {
        return self::usesAnslet()
            ? route('anslet.personal.edit', ['section' => $section?->id])
            : url(config('anslet.header.profile_url'));
    }

    public function isComplete(): bool
    {
        return filled($this->displayName) && filled($this->handle);
    }

    public function label(): string
    {
        return $this->displayName ?: ($this->handle ? '@'.$this->handle : 'Member');
    }

    public function canInteract(): bool
    {
        return ! config('anslet.profile.required') || $this->isComplete();
    }

    public function canDirectMessage(): bool
    {
        // Even with optional profiles, both people need a name or handle to find each other.
        return $this->canInteract() && (filled($this->displayName) || filled($this->handle));
    }
}
