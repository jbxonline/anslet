<?php

namespace Anslet\Roles;

use Anslet\Enums\DashboardAccess;
use Anslet\Models\RoleRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\Contracts\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

class SpatieRoleDriver implements RoleDriver
{
    private PermissionRegistrar $registrar;

    public function __construct()
    {
        if (! class_exists(PermissionRegistrar::class) || ! app()->bound(PermissionRegistrar::class)) {
            throw new LogicException('Install spatie/laravel-permission and register its provider to use the Anslet spatie role driver.');
        }

        if (! in_array(HasRoles::class, class_uses_recursive(RoleUsers::model()), true)) {
            throw new LogicException('The Anslet spatie role driver requires the HasRoles trait on the host user model.');
        }

        $this->registrar = app(PermissionRegistrar::class);
    }

    public function query(bool $countUsers = false): Builder
    {
        $query = $this->registrar->getRoleClass()::query()->where('guard_name', auth()->getDefaultDriver());

        if ($this->registrar->teams) {
            $key = $this->registrar->teamsKey;
            $team = $this->registrar->getPermissionsTeamId();
            if ($team === null) {
                throw new LogicException('Set the active Spatie team before using Anslet roles.');
            }
            $query->where(fn ($query) => $query->whereNull($key)->orWhere($key, $team));
        }

        if ($countUsers) {
            $query->withCount(['users' => function ($users) {
                if ($this->registrar->teams) {
                    $users->where(config('permission.table_names.model_has_roles').'.'.$this->registrar->teamsKey,
                        $this->registrar->getPermissionsTeamId());
                }
            }]);
        }

        return $query;
    }

    public function present(Collection $roles): Collection
    {
        $settings = RoleRecord::query()->where('driver', 'spatie')
            ->whereIn('spatie_role_id', $roles->map(fn ($role) => (string) $role->getKey()))
            ->get()->keyBy('spatie_role_id');

        return $roles->map(function (Model $role) use ($settings) {
            /** @var RoleRecord|null $record */
            $record = $settings->get($role->getKey());

            return new Role(
                $role->getKey(), 'spatie', $record?->display_name ?? $role->getAttribute('name'),
                $record?->color ?? Role::DEFAULT_COLOR, $record?->icon ?? Role::DEFAULT_ICON,
                $role->getAttribute('name'), $role->getAttribute('users_count'),
                $this->isProtected($role->getAttribute('name'), $role->getKey()),
                $this->registrar->teams && $role->getAttribute($this->registrar->teamsKey) === null,
            );
        });
    }

    private function isProtected(string $name, int|string|null $id = null): bool
    {
        return in_array($name, config('anslet.roles.protected_spatie_roles'), true)
            || DashboardAccess::ManageRoles->matchesRole($name, $id);
    }

    public function save(?Model $role, array $attributes): Model
    {
        $name = Arr::pull($attributes, 'name', $role?->getAttribute('name') ?? $attributes['display_name']);
        if ($this->isProtected($name)) {
            throw ValidationException::withMessages(['name' => 'The host has reserved this role name.']);
        }

        if ($name !== $role?->getAttribute('name')) {
            $query = $this->query()->where('name', $name);
            if ($role) {
                $query->whereKeyNot($role->getKey());
            }
            if ($query->exists()) {
                throw ValidationException::withMessages(['name' => 'This Spatie role already exists.']);
            }

            if ($role) {
                $role->update(['name' => $name]);
            } else {
                $role = $this->registrar->getRoleClass()::create([
                    'name' => $name, 'guard_name' => auth()->getDefaultDriver(),
                ]);
            }
        }

        /** @var RoleRecord $settings */
        $settings = RoleRecord::query()->firstOrNew(['driver' => 'spatie', 'spatie_role_id' => (string) $role->getKey()]);
        $settings->display_name ??= $role->getAttribute('name');
        $settings->fill($attributes)->save();

        return $role;
    }

    public function delete(Model $role): void
    {
        if ($role->delete()) {
            RoleRecord::query()->where('driver', 'spatie')->where('spatie_role_id', (string) $role->getKey())->delete();
        }
    }

    public function members(Model $role): BelongsToMany
    {
        /** @var Model&SpatieRole $role */
        $members = $role->users();
        if ($this->registrar->teams) {
            $members->wherePivot($this->registrar->teamsKey, $this->registrar->getPermissionsTeamId());
        }

        return $members;
    }

    public function assign(Collection $users, Model $role): void
    {
        // Use the per-user API for both Spatie 7 and 8, including host events.
        foreach ($users as $user) {
            $user->assignRole($role);
        }
    }

    public function remove(Collection $users, Model $role): void
    {
        foreach ($users as $user) {
            $user->removeRole($role);
        }
    }

    public function hasRole(Model $user, Model $role): bool
    {
        /** @var Model&HasRoles $user */
        $user->unsetRelation('roles');

        return $user->hasRole($role);
    }

    public function rolesFor(Model $user): Collection
    {
        /** @var Model&HasRoles $user */
        return $user->roles()->where('guard_name', auth()->getDefaultDriver())->get();
    }
}
