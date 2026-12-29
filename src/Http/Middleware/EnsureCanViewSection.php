<?php

namespace Anslet\Http\Middleware;

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Facades\AnsletRoles;
use Anslet\Models\Section;
use Closure;
use Illuminate\Auth\AuthenticationException;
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
        $user = request()->user();
        if (EnsureAdmin::allowed($user)) {
            return true;
        }

        // Polls and writes must check the supplied section, including after a write lock.
        if ($section->type !== SectionType::SupportHome && (request()->expectsJson() || ! request()->isMethod('GET'))) {
            return self::granted($section, $user);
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

        $user = $request->user();
        $visible = ($sections ?? Section::inDisplayOrder())->reject(fn (Section $section) => $section->visibility === SectionVisibility::Hidden);
        if (! EnsureAdmin::allowed($user)) {
            $roles = $user && $visible->contains('visibility', SectionVisibility::Private) ? self::roleKeys($user) : [];
            $home = $visible->firstWhere('type', SectionType::SupportHome);
            $visible = $visible->filter(fn (Section $section) => self::granted($section, $user, $roles));

            // Before per-section permissions, Home inherited the signed-in reader's other sections.
            if ($user && $home && $home->visibility === null && $visible->isNotEmpty()) {
                $visible->prepend($home);
            }
        }

        $request->attributes->set(self::class, $visible);

        return $visible;
    }

    /** @return Collection<int, Section> */
    public static function navigationSections(?Collection $sections = null): Collection
    {
        $visible = self::visibleSections($sections);

        return EnsureAdmin::allowed(request()->user()) ? $visible : $visible->where('show_in_navigation', true);
    }

    /** @param BaseCollection<int|string, Authenticatable> $users */
    public static function audience(Section $section, BaseCollection $users): BaseCollection
    {
        if (! $section->type->isInteractive()) {
            return collect();
        }

        if (in_array($section->visibility, [SectionVisibility::Public, SectionVisibility::Registered], true) && ! Gate::has('anslet.view-section')) {
            return $users;
        }

        $roles = $section->visibility === SectionVisibility::Private && $section->roles
            ? AnsletRoles::roleKeysForUsers($users->whereInstanceOf(Model::class), $section->roles) : [];

        return $users->filter(fn (Authenticatable $user) => EnsureAdmin::allowed($user)
            || self::granted($section, $user, $user instanceof Model ? ($roles[$user->getKey()] ?? []) : []));
    }

    private static function roleKeys(Authenticatable $user): array
    {
        return $user instanceof Model && $user->exists ? AnsletRoles::rolesFor($user)->map->key()->all() : [];
    }

    private static function granted(Section $section, ?Authenticatable $user, ?array $roles = null): bool
    {
        $gate = match ($section->type) {
            SectionType::KnowledgeBase, SectionType::Documentation, SectionType::Faq => 'anslet.read-section',
            SectionType::SupportHome => null,
            default => 'anslet.view-section',
        };
        $hasGate = $gate && Gate::has($gate);
        $allowed = match ($section->visibility) {
            SectionVisibility::Public => true,
            SectionVisibility::Registered => $user !== null,
            SectionVisibility::Private => $user && $section->roles && array_intersect($section->roles, $roles ?? self::roleKeys($user)),
            SectionVisibility::Hidden => false,
            null => $user && $hasGate,
        };

        return $allowed && (! $hasGate || Gate::forUser($user)->allows($gate, $section));
    }

    /** @throws AuthenticationException */
    public function handle(Request $request, Closure $next): Response
    {
        $section = $request->route('section');
        if (! $section instanceof Section || ! self::allowed($section)) {
            if (! $request->user()) {
                throw new AuthenticationException;
            }
            abort(403);
        }

        return $next($request);
    }
}
