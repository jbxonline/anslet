<?php

namespace Anslet\Roles;

use Anslet\Models\RoleRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CustomRoleDriver implements RoleDriver
{
    public function query(bool $countUsers = false): Builder
    {
        return RoleRecord::query()->where('driver', 'custom')
            ->when($countUsers, fn ($query) => $query->withCount('users'));
    }

    public function present(Collection $roles): Collection
    {
        return $roles->map(fn (RoleRecord $role) => new Role(
            $role->getKey(), 'custom', $role->display_name, $role->color, $role->icon,
            users_count: $role->users_count ?? null,
        ));
    }

    public function save(?Model $role, array $attributes): Model
    {
        /** @var RoleRecord|null $role */
        $role ??= new RoleRecord(['driver' => 'custom']);
        $role->fill($attributes);
        if ($role->isDirty('display_name') && $this->query()->where('display_name', $role->display_name)
            ->when($role->exists, fn ($query) => $query->whereKeyNot($role->getKey()))->exists()) {
            throw ValidationException::withMessages(['display_name' => 'This role already exists.']);
        }
        $role->save();

        return $role;
    }

    public function delete(Model $role): void
    {
        $this->members($role)->detach();
        $role->delete();
    }

    public function members(Model $role): BelongsToMany
    {
        /** @var RoleRecord $role */
        return $role->users();
    }

    public function assign(Collection $users, Model $role): void
    {
        $ids = $users->map(fn ($user) => $user->getKey())->all();
        $this->members($role)->wherePivotIn('user_id', $ids)->syncWithoutDetaching($ids);
    }

    public function remove(Collection $users, Model $role): void
    {
        $this->members($role)->detach($users->map(fn ($user) => $user->getKey())->all());
    }

    public function hasRole(Model $user, Model $role): bool
    {
        return $this->members($role)->whereKey($user->getKey())->exists();
    }

    public function rolesFor(Model $user): Collection
    {
        return $this->query()->whereHas('users', fn ($query) => $query->whereKey($user->getKey()))->get();
    }
}
