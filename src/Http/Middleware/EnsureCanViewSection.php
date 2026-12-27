<?php

namespace Anslet\Http\Middleware;

use Anslet\Enums\SectionType;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\Section;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class EnsureCanViewSection
{
    public static function allowed(Section $section): bool
    {
        if (EnsureAdmin::allowed(auth()->user())) {
            return true;
        }

        // Polls and writes have no menu. Check the supplied section, even after a write lock.
        if ($section->type->audienceKey() && (request()->expectsJson() || ! request()->isMethod('GET'))) {
            return $section->is_active && self::granted($section, request()->user());
        }

        return self::visibleSections()->contains($section);
    }

    /**
     * @param  Collection<int, Section>|null  $sections  The dashboard's already ordered list, when available.
     * @return Collection<int, Section>
     */
    public static function visibleSections(?Collection $sections = null): Collection
    {
        $request = request();
        if ($request->attributes->has(self::class)) {
            return $request->attributes->get(self::class);
        }

        $active = ($sections ?? Section::inDisplayOrder())->where('is_active', true);
        $visible = $active;
        if (! EnsureAdmin::allowed($request->user())) {
            $roles = null;
            foreach (SectionType::cases() as $type) {
                if ($key = $type->audienceKey()) {
                    $relation = $key.'Settings';
                    $group = $active->where('type', $type)->load($relation);
                    if ($group->contains(fn ($section) => $section->$relation?->roles)) {
                        $roles ??= self::roleKeys($request->user());
                    }
                }
            }
            $visible = $active->filter(fn ($section) => self::granted($section, $request->user(), $roles));
            $home = $active->firstWhere('type', SectionType::SupportHome);
            if ($home && $visible->isNotEmpty()) {
                $visible->prepend($home);
            }
        }

        $request->attributes->set(self::class, $visible);

        return $visible;
    }

    /** @param BaseCollection<int|string, Authenticatable> $users */
    public static function audience(Section $section, BaseCollection $users): BaseCollection
    {
        if (! $section->is_active || ! $section->type->isInteractive()) {
            return collect();
        }

        $settings = $section->{$section->type->audienceKey().'Settings'};
        if ($settings?->visibility === 'public' && ! Gate::has('anslet.view-section')) {
            return $users;
        }

        $roles = $settings?->visibility === 'private' && $settings->roles
            ? AnsletRoles::roleKeysForUsers($users->whereInstanceOf(Model::class), $settings->roles) : [];

        return $users->filter(fn (Authenticatable $user) => EnsureAdmin::allowed($user)
            || self::granted($section, $user, $user instanceof Model ? ($roles[$user->getKey()] ?? []) : []));
    }

    private static function roleKeys(Authenticatable $user): array
    {
        return $user instanceof Model && $user->exists ? AnsletRoles::rolesFor($user)->map->key()->all() : [];
    }

    private static function granted(Section $section, Authenticatable $user, ?array $roles = null): bool
    {
        if ($key = $section->type->audienceKey()) {
            $settings = $section->{$key.'Settings'};
            // Existing forums and chats keep their host gate until an admin chooses an audience.
            $allowed = match ($settings?->visibility) {
                'public' => true,
                'private' => $settings->roles && array_intersect($settings->roles, $roles ?? self::roleKeys($user)),
                'host', null => $section->type->isInteractive() && Gate::has('anslet.view-section'),
                default => false,
            };

            return $allowed && (! Gate::has('anslet.view-section') || Gate::forUser($user)->allows('anslet.view-section', $section));
        }

        $gate = match ($section->type) {
            SectionType::KnowledgeBase, SectionType::Faq => 'anslet.read-section',
            default => null,
        };

        return $gate && Gate::has($gate) && Gate::forUser($user)->allows($gate, $section);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $section = $request->route('section');
        abort_unless($section instanceof Section && self::allowed($section), 403);

        return $next($request);
    }
}
