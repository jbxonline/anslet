<?php

namespace Anslet\Roles;

use Anslet\Support\TicketAssignments;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Throwable;

readonly class RoleManager
{
    public function __construct(private RoleDriver $driver) {}

    /** @return Collection<int, Role> */
    public function all(bool $countUsers = true): Collection
    {
        return $this->driver->present($this->driver->query($countUsers)->get())
            ->sortBy('display_name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    public function find(int|string $id): Role
    {
        return $this->present($this->driver->query()->findOrFail($id));
    }

    public function forDashboard(string $key, bool $editing = true): Role
    {
        [$driver, $id] = array_pad(explode('-', $key, 2), 2, '');
        abort_unless($driver === config('anslet.roles.driver')
            && (ctype_digit($id) || Str::isUuid($id) || Str::isUlid($id)), 404);

        $role = $this->find($id);
        abort_if($role->protected || ($editing && $role->global), 403);

        return $role;
    }

    /** @throws Throwable */
    public function create(array $attributes): Role
    {
        return $this->save(null, $attributes);
    }

    /** @throws Throwable */
    public function update(Role $role, array $attributes): Role
    {
        return $this->save($role, $attributes);
    }

    /** @throws Throwable */
    private function save(?Role $role, array $attributes): Role
    {
        $required = $role ? ['sometimes', 'required'] : ['required'];
        $validated = Validator::make($attributes, [
            'display_name' => [...$required, 'string', 'max:255'],
            'name' => $this->driver instanceof SpatieRoleDriver ? ['sometimes', 'required', 'string', 'max:255'] : ['missing'],
            'icon' => ['string', Rule::in(Role::ICONS)],
            'color' => ['string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
        ])->validate();

        return DB::transaction(function () use ($role, $validated) {
            $model = $role ? $this->resolve($role, editing: true) : null;

            $saved = $this->present($this->driver->save($model, $validated));
            if ($role && $saved->name !== $role->name) {
                // A Spatie role name may also be the host's admin rule.
                TicketAssignments::returnUnavailable();
            }

            return $saved;
        });
    }

    /** @throws Throwable */
    public function delete(Role $role): void
    {
        DB::transaction(function () use ($role) {
            $this->driver->delete($this->resolve($role, editing: true));
            TicketAssignments::returnUnavailable();
        });
    }

    public function members(Role $role): BelongsToMany
    {
        return $this->driver->members($this->resolve($role));
    }

    /** @throws Throwable */
    public function assign(Model $user, Role $role): void
    {
        $this->assignMany([$user], $role);
    }

    /**
     * @param  iterable<Model>  $users
     *
     * @throws Throwable
     */
    public function assignMany(iterable $users, Role $role): void
    {
        $this->changeMembers($users, $role, true);
    }

    /** @throws Throwable */
    public function remove(Model $user, Role $role): void
    {
        $this->removeMany([$user], $role);
    }

    /**
     * @param  iterable<Model>  $users
     *
     * @throws Throwable
     */
    public function removeMany(iterable $users, Role $role): void
    {
        $this->changeMembers($users, $role, false);
    }

    /** @throws Throwable */
    private function changeMembers(iterable $users, Role $role, bool $assign): void
    {
        DB::transaction(function () use ($users, $role, $assign) {
            $model = $this->resolve($role, membership: true);
            $users = collect($users)->each($this->checkUser(...))->unique(fn ($user) => $user->getKey())->values();
            if ($assign) {
                $this->driver->assign($users, $model);
            } else {
                $this->driver->remove($users, $model);
                TicketAssignments::returnUnavailable(userIds: $users->map(fn ($user) => (string) $user->getAuthIdentifier())->all());
            }
        });
    }

    public function hasRole(Model $user, Role $role): bool
    {
        $this->checkUser($user);

        return $this->driver->hasRole($user, $this->resolve($role));
    }

    /** @return Collection<int, Role> */
    public function rolesFor(Model $user): Collection
    {
        $this->checkUser($user);

        return $this->driver->present($this->driver->rolesFor($user));
    }

    /** @return array<int|string, list<string>> Selected role keys by user ID. */
    public function roleKeysForUsers(Collection $users, array $keys): array
    {
        if ($users->isEmpty()) {
            return [];
        }

        $users->each($this->checkUser(...));
        $ids = $users->map(fn ($user) => $user->getKey())->all();
        $prefix = config('anslet.roles.driver').'-';
        $roles = collect($keys)->filter(fn ($key) => str_starts_with($key, $prefix))
            ->map(fn ($key) => Str::after($key, $prefix));

        $memberships = [];
        foreach ($this->driver->query()->whereKey($roles->all())->get() as $role) {
            // Use the driver's relation to preserve the guard, user type and active team.
            $members = $this->driver->members($role);
            foreach ($members->whereKey($ids)->pluck($members->getQualifiedRelatedKeyName()) as $id) {
                $memberships[$id][] = $prefix.$role->getKey();
            }
        }

        return $memberships;
    }

    private function checkUser(Model $user): void
    {
        if (! $user->exists || ! is_a($user, RoleUsers::model())) {
            throw new InvalidArgumentException('Expected a saved user from the active auth provider.');
        }
    }

    private function resolve(Role $role, bool $editing = false, bool $membership = false): Model
    {
        if ($role->driver !== config('anslet.roles.driver')) {
            throw new ModelNotFoundException;
        }

        $query = $this->driver->query();
        if (! $editing && ! $membership) {
            return $query->findOrFail($role->id);
        }

        $model = $query->lockForUpdate()->findOrFail($role->id);
        $current = $this->present($model);
        if ($current->protected || ($editing && $current->global)) {
            throw new AuthorizationException;
        }

        return $model;
    }

    private function present(Model $model): Role
    {
        return $this->driver->present(collect([$model]))->first();
    }
}
