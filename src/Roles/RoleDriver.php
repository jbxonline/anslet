<?php

namespace Anslet\Roles;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

interface RoleDriver
{
    public function query(bool $countUsers = false): Builder;

    /** @return Collection<int, Role> */
    public function present(Collection $roles): Collection;

    public function save(?Model $role, array $attributes): Model;

    public function delete(Model $role): void;

    public function members(Model $role): BelongsToMany;

    /** @param Collection<int, Model> $users */
    public function assign(Collection $users, Model $role): void;

    /** @param Collection<int, Model> $users */
    public function remove(Collection $users, Model $role): void;

    public function hasRole(Model $user, Model $role): bool;

    public function rolesFor(Model $user): Collection;
}
