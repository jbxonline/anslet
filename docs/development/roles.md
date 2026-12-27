# Roles

Run `php artisan migrate` to install the Anslet role tables. The dashboard uses the active guard's Eloquent user model, its primary key and its `name` and `email` columns. Use the same database connection for these models and Anslet. Set up the host's user model before migrating so the membership key matches it.

## Enable role management

In [`config/anslet.php`](../../config/anslet.php), grant [dashboard access](../../README.md#configuration) through `admins` and choose which administrators can manage roles through `role_managers`. Both settings start empty. You can combine email addresses and Spatie roles in each rule.

```php
'admins' => [
    'emails' => ['owner@example.com'],
    'role' => 'support-admin',
],
'role_managers' => [
    'emails' => ['owner@example.com'],
    'role' => 'access-manager',
],
```

The owner can manage roles. A different user needs both `support-admin` and `access-manager`. To use only email addresses, leave the roles empty. Email matches are exact and require a verified address when the user model implements `MustVerifyEmail`.

Both settings accept a Spatie role name (`role`) or ID (`role_id`) on the active guard, even with the custom driver. A non-null ID takes precedence over the name. An email match still satisfies that rule.

Anslet checks both permissions on every role request. Administrators without role management access see no **Roles** link in the account menu and receive a 403 on direct requests. Granting role management alone gives no dashboard access.

## Optional gate overrides

If your application already has its own authorization rules, define either or both gates in `AppServiceProvider::boot()`. Replace the example user methods with checks from your application.

```php
namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('anslet.admin', fn (User $user) => $user->isSupportAdmin());
        Gate::define('anslet.manage-roles', fn (User $user) => $user->isAccountOwner());
    }
}
```

| Defined gate | Replaces | Scope |
| --- | --- | --- |
| `anslet.admin` | `admins` | All administrator checks, including section visibility and moderation |
| `anslet.manage-roles` | `role_managers` | Role pages and membership changes for administrators |

A defined gate decides its check even when it denies a user listed in configuration. Without that gate, Anslet uses the corresponding settings. A catch-all `Gate::before` alone cannot override either rule. Laravel's normal authorization callbacks apply once the gate is defined.

When upgrading, an existing `anslet.manage-roles` gate keeps working. To switch to configuration, add `role_managers` to your published configuration and remove that gate definition.

## Choose a driver

In `config/anslet.php`, configure the `roles` array.

```php
'roles' => [
    'driver' => 'spatie',
    'protected_spatie_roles' => ['super-admin', 'billing-owner'],
],
```

| | `custom` (default) | `spatie` |
| --- | --- | --- |
| Role identity | Anslet role ID | Host Spatie role ID |
| Display name, color and icon | Stored in `anslet_roles` | Stored in `anslet_roles` against `spatie_role_id` |
| Membership | `anslet_role_user` | Spatie's user role APIs |
| Effect of deleting a role | Removes the Anslet role and its memberships | Deletes the real host role and removes its assignments |

Switching drivers keeps each set of roles and assignments separate. Existing dashboard links and [private forum](../../README.md#forums) selections identify their driver. Switching back restores access to the original set. There is no automatic transfer of permissions or users. Review private forum selections when switching drivers. A custom role can grant access to a forum that lists it. It never grants dashboard access.

### Spatie setup

Install and configure [Laravel Permission](https://spatie.be/docs/laravel-permission) in the host, run its migrations and add `HasRoles` to the user model. Anslet uses the configured Spatie role model and the active auth guard. If teams are enabled, set the active team before using Anslet. Team-specific roles are scoped to that team. Global roles allow membership changes within the active team only. The host controls global definitions and the user directory's visibility through its user model scopes.

Existing roles appear immediately, including roles created outside Anslet. Until you save presentation settings, Anslet shows the current Spatie name with a default color and icon. Renaming a role preserves its saved appearance. Changing its **Spatie role name** can break checks that use the old name. Set `admins.role_id` or `role_managers.role_id` for access that survives a rename.

Anslet marks the Spatie role configured under `role_managers` as **Protected**, even if a gate overrides the access check. With `role_managers.role_id`, protection follows the ID across renames. Otherwise, `role_managers.role` reserves that name, including before the role exists. Create and assign this role in the host application.

Add any other sensitive role names to `roles.protected_spatie_roles`, especially roles used by custom gates. Anslet cannot infer them from PHP code. Both the dashboard and facade block edits, deletion and membership changes for protected roles and reject creating or renaming a role to a reserved name. Update name-based settings if the host renames a protected role.

## Manage users

Open **Roles → Manage users**. Search by name or email and choose **All users**, **Members** or **Non-members**. Select one or more people on the current page of 25, then choose **Add to role** or **Remove from role**. These actions preserve all other roles. If a selected user no longer exists or falls outside the host model's query scope, the whole submission fails.

## Use the facade

The host can use `Anslet\Facades\AnsletRoles` in trusted application code, including commands and jobs. The dashboard access checks apply to HTTP routes. Authorize callers in your own endpoints before using the facade.

```php
use Anslet\Facades\AnsletRoles;

$role = AnsletRoles::create([
    'display_name' => 'Beta Testers',
    'color' => '#B45309',
    'icon' => 'star',
]);
$role = AnsletRoles::update($role, ['display_name' => 'Early Access']);

AnsletRoles::assign($user, $role);
AnsletRoles::assignMany($users, $role);

$isMember = AnsletRoles::hasRole($user, $role);
$roles = AnsletRoles::rolesFor($user);

AnsletRoles::remove($user, $role);
AnsletRoles::removeMany($users, $role);
```

When creating a Spatie role through the facade, you can supply a separate `name` such as `beta-tester`. If omitted, the initial display name becomes the Spatie name. Later edits to `display_name` leave that name intact. The dashboard always asks explicitly for the Spatie name.

Pass saved user models or an iterable of them. Use `AnsletRoles::all()` to list roles with user counts, `AnsletRoles::find($id)` to load a role by the active driver's ID, and `AnsletRoles::delete($role)` for permanent deletion. Colors use six hexadecimal digits after `#`. The icon options are `shield`, `star`, `user`, `heart`, `chat`, `flag`, `book` and `bolt`.
