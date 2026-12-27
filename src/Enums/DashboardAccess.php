<?php

namespace Anslet\Enums;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Traits\HasRoles;

enum DashboardAccess: string
{
    case Admin = 'admins';
    case ManageRoles = 'role_managers';

    public function allows(?Authenticatable $user): bool
    {
        if (! $user) {
            return false;
        }

        $gate = match ($this) {
            self::Admin => 'anslet.admin',
            self::ManageRoles => 'anslet.manage-roles',
        };

        // A catch-all Gate::before callback alone must not override configuration.
        if (Gate::has($gate)) {
            return Gate::forUser($user)->allows($gate);
        }

        return $this->hasEmail($user) || $this->hasRole($user);
    }

    private function hasEmail(Authenticatable $user): bool
    {
        $emails = config("anslet.$this->value.emails");
        $email = $user->email ?? null;

        return is_array($emails) && is_string($email) && filled($email)
            && in_array($email, $emails, true)
            && (! $user instanceof MustVerifyEmail || $user->hasVerifiedEmail());
    }

    private function hasRole(Authenticatable $user): bool
    {
        $settings = config("anslet.$this->value");
        $identifier = $settings['role_id'] ?? $settings['role'] ?? null;
        if ((! is_int($identifier) && ! is_string($identifier)) || blank($identifier)
            || ! in_array(HasRoles::class, class_uses_recursive($user), true)) {
            return false;
        }

        /** @var Authenticatable&HasRoles $user */
        $roles = $user->roles()->where('guard_name', auth()->getDefaultDriver());
        $role = isset($settings['role_id'])
            ? $roles->whereKey($identifier)->first()
            : $roles->where('name', $identifier)->first();

        // A case-insensitive database match must not grant access via an unprotected role.
        return $role && $this->matchesRole($role->name, $role->getKey());
    }

    // Use the same exact role for access checks and protection in the Spatie driver.
    public function matchesRole(string $name, int|string|null $id = null): bool
    {
        $roleId = config("anslet.$this->value.role_id");
        if ($roleId !== null) {
            return $id !== null && (is_int($roleId) || is_string($roleId)) && (string) $id === (string) $roleId;
        }

        return filled($name) && $name === config("anslet.$this->value.role");
    }
}
