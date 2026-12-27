<?php

use Anslet\Facades\AnsletRoles;
use Anslet\Tests\Fixtures\TeamRole;
use Anslet\Tests\Fixtures\User as SpatieUser;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

pest()->use(WithCustomPath::class);

function createRoleUser(string $name, string $email): User
{
    return config('auth.providers.users.model')::forceCreate([
        'name' => $name, 'email' => $email, 'email_verified_at' => now(), 'password' => 'unused',
    ]);
}

function enableSpatieRoles(bool $teams = false): void
{
    config([
        'anslet.roles.driver' => 'spatie',
        'auth.providers.users.model' => SpatieUser::class,
        'permission.teams' => $teams,
    ]);
    app(PermissionRegistrar::class)->initializeCache();
    (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
}

beforeEach(function () {
    $this->loadLaravelMigrations();
    config(['auth.providers.users.model' => User::class, 'anslet.admins.emails' => ['owner@example.test']]);
    $this->owner = createRoleUser('Owner', 'owner@example.test');
    $this->actingAs($this->owner);
    $this->url = '/ops/support/roles';
});

it('denies role management by default even with a catch-all gate callback', function () {
    Gate::before(fn () => true);
    $this->get('/ops/support')->assertOk()->assertDontSee($this->url);
    $this->get($this->url)->assertForbidden();
    $this->post($this->url, ['display_name' => 'Test'])->assertForbidden();
    $this->assertDatabaseCount('anslet_roles', 0);
});

it('requires both configured grants and rechecks them before changing memberships', /** @throws Throwable */ function () {
    config(['anslet.role_managers.emails' => [$this->owner->email]]);
    $role = AnsletRoles::create(['display_name' => 'Reviewers']);
    $url = $this->url.'/'.$role->key().'/users';
    $assignment = ['action' => 'assign', 'users' => [$this->owner->id]];
    $this->get('/ops/support')->assertOk()->assertSee($this->url);
    $this->get($url)->assertOk();

    config(['anslet.role_managers.emails' => ['other@example.test']]);
    $this->get('/ops/support')->assertOk()->assertDontSee($this->url);
    $this->post($url, $assignment)->assertForbidden();

    config(['anslet.admins.emails' => [], 'anslet.role_managers.emails' => [$this->owner->email]]);
    $this->get($this->url)->assertForbidden();
    $this->post($url, $assignment)->assertForbidden();
    $this->assertDatabaseCount('anslet_role_user', 0);
});

it('checks email verification for role managers independently of the admin gate', function () {
    enableSpatieRoles();
    $user = createRoleUser('Manager', 'manager@example.test');
    $user->setAttribute('email_verified_at', null);
    Gate::define('anslet.admin', fn (User $candidate) => $candidate->is($user));
    config(['anslet.role_managers.emails' => [$user->getAttribute('email')]]);

    $this->actingAs($user)->get('/ops/support')->assertOk()->assertDontSee($this->url);
    $this->get($this->url)->assertForbidden();
    $user->setAttribute('email_verified_at', now());
    $this->get('/ops/support')->assertOk()->assertSee($this->url);
    $this->get($this->url)->assertOk();

    config(['anslet.admins.emails' => [$user->getAttribute('email')]]);
    Gate::define('anslet.admin', fn () => false);
    Gate::define('anslet.manage-roles', fn () => true);
    $this->get($this->url)->assertForbidden();
});

it('rechecks the host gate for direct submissions and denies non-admins even when granted', /** @throws Throwable */ function () {
    Gate::define('anslet.manage-roles', fn (User $user) => $user->is($this->owner));
    $role = AnsletRoles::create(['display_name' => 'Reviewers']);
    $url = $this->url.'/'.$role->key();
    $this->get('/ops/support')->assertOk()->assertSee($this->url);
    $this->get($url.'/edit')->assertOk();
    $this->get($url.'/users')->assertOk();
    config(['anslet.role_managers.emails' => [$this->owner->email]]);
    Gate::define('anslet.manage-roles', fn () => false);
    $this->get('/ops/support')->assertDontSee($this->url);
    foreach ([$this->url, $this->url.'/create', $url.'/edit', $url.'/delete', $url.'/users'] as $page) {
        $this->get($page)->assertForbidden();
    }
    $this->post($this->url, ['display_name' => 'Other'])->assertForbidden();
    $this->put($url, ['display_name' => 'Other'])->assertForbidden();
    $this->post($url.'/users', ['action' => 'assign', 'users' => [1]])->assertForbidden();
    $this->delete($url)->assertForbidden();
    $this->assertDatabaseHas('anslet_roles', ['display_name' => 'Reviewers']);
    $this->assertDatabaseCount('anslet_role_user', 0);

    Gate::define('anslet.manage-roles', fn () => true);
    config(['anslet.admins.emails' => []]);
    $this->get($this->url)->assertForbidden();
    $this->post($url.'/users')->assertForbidden();
    auth()->logout();
    $this->get($this->url)->assertRedirect('/sign-in');
});

it('manages custom roles without requiring Spatie on the user model', /** @throws Throwable */ function () {
    config(['anslet.role_managers.emails' => [$this->owner->email]]);
    $this->get($this->url)->assertOk()->assertSee('No roles yet');
    $this->get($this->url.'/create')->assertOk()->assertDontSee('Spatie role name');
    $this->post($this->url, [
        'display_name' => 'Beta <Testers>', 'color' => '#01eAf5', 'icon' => 'star', 'driver' => 'spatie', 'spatie_role_id' => 100,
    ])->assertRedirect($this->url);

    $role = AnsletRoles::all()->sole();
    $url = $this->url.'/'.$role->key();
    expect($role->driver)->toBe('custom')->and($role->name)->toBeNull();
    $this->assertDatabaseHas('anslet_roles', ['spatie_role_id' => null, 'color' => '#01eAf5', 'icon' => 'star']);
    $this->get($this->url)->assertOk()->assertSee('Beta <Testers>')->assertSee('#01eAf5')->assertSee($url.'/edit')->assertDontSee('Spatie');
    $this->get($url.'/edit')->assertOk()->assertSee('Beta <Testers>')->assertSee('value="star" required checked', false);

    $this->put($url, ['display_name' => 'Readers'])->assertRedirect($this->url);
    expect(AnsletRoles::find($role->id)->display_name)->toBe('Readers');
    AnsletRoles::assign($this->owner, $role);
    $this->get($url.'/delete')->assertOk()->assertSee('Readers');
    $this->delete($url)->assertRedirect($this->url);
    $this->assertDatabaseCount('anslet_roles', 0);
    $this->assertDatabaseCount('anslet_role_user', 0);
});

it('rejects invalid display settings without modifying the role', /** @throws Throwable */ function () {
    Gate::define('anslet.manage-roles', fn () => true);
    $role = AnsletRoles::create(['display_name' => 'Members']);
    $url = $this->url.'/'.$role->key();
    $this->post($this->url, ['display_name' => 'Members'])->assertSessionHasErrors('display_name');
    $this->from($url.'/edit')->put($url, [
        'display_name' => [], 'color' => '#ff0000;background:url(x)', 'icon' => '../unsafe', 'name' => 'root',
    ])->assertSessionHasErrors(['display_name', 'color', 'icon', 'name']);
    $this->get($url.'/edit')->assertOk()->assertSee('display name');
    expect(AnsletRoles::find($role->id)->display_name)->toBe('Members');
});

it('preserves later edits when an older role object is used for a partial update', /** @throws Throwable */ function (string $driver) {
    if ($driver === 'spatie') {
        enableSpatieRoles();
    }
    $role = AnsletRoles::create(['display_name' => 'Readers']);
    AnsletRoles::update($role, ['color' => '#be1234', 'icon' => 'book']);
    $updated = AnsletRoles::update($role, ['display_name' => 'Contributors']);
    expect($updated->display_name)->toBe('Contributors')
        ->and($updated->name)->toBe($driver === 'spatie' ? 'Readers' : null)
        ->and($updated->color)->toBe('#be1234')
        ->and($updated->icon)->toBe('book');
})->with(['custom', 'spatie']);

it('lists live Spatie roles for this guard, preserves settings across renames and uses the real role for edits and deletion', function () {
    enableSpatieRoles();
    Gate::define('anslet.manage-roles', fn () => true);
    $other = Role::create(['name' => 'other-guard', 'guard_name' => 'api']);
    $existing = Role::create(['name' => 'support']);
    $url = $this->url.'/spatie-'.$existing->id;
    $this->get($this->url)->assertOk()->assertSee('support')->assertDontSee('other-guard');
    $this->assertDatabaseCount('anslet_roles', 0);
    $this->get($this->url.'/spatie-'.$other->id.'/edit')->assertNotFound();
    $this->delete($this->url.'/spatie-'.$other->id)->assertNotFound();

    $this->get($url.'/edit')->assertOk()->assertSee('Spatie role name');
    $this->put($url, ['display_name' => 'Support Team', 'color' => '#445566', 'icon' => 'chat'])->assertRedirect($this->url);
    $this->assertDatabaseHas('anslet_roles', ['spatie_role_id' => $existing->id, 'display_name' => 'Support Team']);
    $existing->update(['name' => 'support-renamed']);
    $this->get($this->url)->assertSee('support-renamed')->assertSee('Support Team')->assertSee('#445566');
    $this->put($url, ['original_name' => 'support', 'name' => 'support', 'color' => '#123456'])->assertRedirect($this->url);
    expect($existing->refresh()->name)->toBe('support-renamed');
    $this->put($url, ['name' => 'support-final'])->assertRedirect($this->url);
    expect($existing->refresh()->name)->toBe('support-final');

    $this->get($this->url.'/create')->assertOk()->assertSee('Spatie role name');
    $this->post($this->url, ['display_name' => 'Missing name'])->assertSessionHasErrors('name');
    $this->post($this->url, ['name' => 'tester', 'display_name' => 'Beta testers'])->assertRedirect($this->url);
    $this->assertDatabaseHas('roles', ['name' => 'tester', 'guard_name' => 'web']);
    $this->put($url, ['name' => 'tester'])->assertSessionHasErrors('name');
    $this->post($this->url, ['name' => 'tester', 'display_name' => 'Another'])->assertSessionHasErrors('name');
    $this->get($url.'/delete')->assertOk()->assertSee('support-final');
    $this->delete($url)->assertRedirect($this->url);
    $this->assertDatabaseMissing('roles', ['id' => $existing->id]);
    $this->assertDatabaseMissing('anslet_roles', ['spatie_role_id' => $existing->id]);
    Role::findByName('tester')->delete();
    $this->get($this->url)->assertDontSee('Beta testers');
});

it('searches, filters, paginates and updates only the selected users', /** @throws Throwable */ function (string $driver) {
    if ($driver === 'spatie') {
        enableSpatieRoles();
    }
    Gate::define('anslet.manage-roles', fn () => true);
    $role = AnsletRoles::create(['display_name' => 'Staff'] + ($driver === 'spatie' ? ['name' => 'staff'] : []));
    $url = $this->url.'/'.$role->key().'/users';
    $first = createRoleUser('Abigail', 'first@example.test');
    $second = createRoleUser('Boris', 'second@example.test');
    foreach (range(1, 25) as $i) {
        createRoleUser("Test user $i", "tester$i@example.test");
    }
    $this->get($url.'?query=EXAMPLE')->assertOk()->assertSee('Page 1 of 2')->assertSee('query=EXAMPLE')->assertSee('Abigail');
    $this->get($url.'?query=EXAMPLE&page=2')->assertSee('Page 2 of 2')->assertDontSee('Abigail');
    $this->get($url.'?query=bor')->assertSee('second@example.test')->assertDontSee('first@example.test');
    $this->from($url)->post($url, ['action' => 'assign', 'users' => [$first->getKey(), 999]])->assertSessionHasErrors('users');
    expect(AnsletRoles::hasRole($first, $role))->toBeFalse();
    $this->post($url, ['action' => 'assign', 'users' => [$first->getKey(), $second->getKey()]])->assertRedirect($url);
    $this->get($url.'?membership=members')->assertOk()->assertSee('Abigail')->assertSee('Boris')->assertDontSee('tester1@');
    $this->get($url.'?membership=others')->assertOk()->assertDontSee('Abigail')->assertSee('tester1@');
    $this->post($url, ['action' => 'remove', 'users' => [$second->getKey()]])->assertRedirect();
    $this->get($url.'?membership=members')->assertSee('Abigail')->assertDontSee('Boris');
    expect(AnsletRoles::all()->sole()->users_count)->toBe(1);
    if ($driver === 'spatie') {
        $this->assertDatabaseCount('anslet_role_user', 0);
        expect(SpatieUser::query()->findOrFail($first->getKey())->hasRole('staff'))->toBeTrue();
    }
})->with(['custom', 'spatie']);

it('uses the same facade for one or many users without replacing other roles', /** @throws Throwable */ function (string $driver) {
    if ($driver === 'spatie') {
        enableSpatieRoles();
    }
    $a = createRoleUser('First', 'first@example.test');
    $b = createRoleUser('Second', 'second@example.test');
    $staff = AnsletRoles::create(['display_name' => 'Staff'] + ($driver === 'spatie' ? ['name' => 'staff'] : []));
    $other = AnsletRoles::create(['display_name' => 'Other'] + ($driver === 'spatie' ? ['name' => 'other'] : []));
    AnsletRoles::assign($a, $other);
    AnsletRoles::assignMany([$a, $b], $staff);
    AnsletRoles::assign($a, $staff);
    AnsletRoles::removeMany([], $staff);
    expect(AnsletRoles::rolesFor($a))->toHaveCount(2)
        ->and(AnsletRoles::hasRole($a, $staff))->toBeTrue()
        ->and(AnsletRoles::members($staff)->count())->toBe(2);

    AnsletRoles::remove($a, $staff);
    AnsletRoles::removeMany(collect([$a, $b]), $staff);
    expect(AnsletRoles::rolesFor($a)->sole()->id)->toBe($other->id)
        ->and(AnsletRoles::hasRole($b, $staff))->toBeFalse();
})->with(['custom', 'spatie']);

it('protects reserved names, including on direct writes and renames', /** @throws Throwable */ function () {
    enableSpatieRoles();
    Gate::define('anslet.manage-roles', fn () => true);
    $role = AnsletRoles::create(['name' => 'owner', 'display_name' => 'Owner']);
    $url = $this->url.'/'.$role->key();
    config(['anslet.roles.protected_spatie_roles' => ['owner', 'superuser']]);
    $this->get($this->url)->assertSee('Protected')->assertDontSee($url.'/edit');
    $this->post($this->url, ['display_name' => 'Superuser', 'name' => 'superuser'])->assertSessionHasErrors('name');
    $ordinary = AnsletRoles::create(['display_name' => 'Ordinary']);
    $this->put($this->url.'/'.$ordinary->key(), ['name' => 'superuser'])->assertSessionHasErrors('name');
    $this->put($url, ['name' => 'changed'])->assertForbidden();
    $this->delete($url)->assertForbidden();
    $this->post($url.'/users', ['users' => [1], 'action' => 'assign'])->assertForbidden();
    expect(fn () => AnsletRoles::delete($role))->toThrow(AuthorizationException::class);
    $this->assertDatabaseHas('roles', ['name' => 'owner']);
});

it('uses the configured manager role on the active guard even with the custom driver', function () {
    enableSpatieRoles();
    /** @var SpatieUser $manager */
    $manager = createRoleUser('Manager', 'manager@example.test');
    $role = Role::create(['name' => 'managers']);
    $otherGuard = Role::create(['name' => 'managers', 'guard_name' => 'api']);
    $manager->roles()->attach($otherGuard);
    config([
        'anslet.roles.driver' => 'custom',
        'anslet.admins.emails' => [$manager->getAttribute('email')],
        'anslet.role_managers.role' => 'managers',
    ]);

    $this->actingAs($manager)->get($this->url)->assertForbidden();
    $manager->assignRole($role);
    $this->get($this->url)->assertOk();
    $this->post($this->url, ['display_name' => 'managers'])->assertRedirect($this->url);
    $manager->removeRole($role);
    $this->get($this->url)->assertForbidden();
    $this->delete($this->url.'/'.AnsletRoles::all()->sole()->key())->assertForbidden();
});

it('reserves the manager role name alongside explicitly protected names', /** @throws Throwable */ function () {
    enableSpatieRoles();
    config([
        'anslet.role_managers.emails' => [$this->owner->email],
        'anslet.role_managers.role' => 'managers',
        'anslet.roles.protected_spatie_roles' => ['billing'],
    ]);
    $staff = AnsletRoles::create(['display_name' => 'Staff']);
    $this->post($this->url, ['display_name' => 'Managers', 'name' => 'managers'])->assertSessionHasErrors('name');
    $this->put($this->url.'/'.$staff->key(), ['name' => 'managers'])->assertSessionHasErrors('name');
    $this->post($this->url, ['display_name' => 'Billing', 'name' => 'billing'])->assertSessionHasErrors('name');

    $role = Role::create(['name' => 'managers']);
    $url = $this->url.'/spatie-'.$role->id;
    Gate::define('anslet.manage-roles', fn () => true);
    $this->get($this->url)->assertOk()->assertSee('Protected')->assertDontSee($url.'/users');
    $this->get($url.'/edit')->assertForbidden();
    $this->put($url, ['name' => 'other'])->assertForbidden();
    $this->delete($url)->assertForbidden();
    $this->post($url.'/users', ['action' => 'assign', 'users' => [$this->owner->id]])->assertForbidden();
});

it('uses the manager role id over the name for access and protection across renames', /** @throws Throwable */ function () {
    enableSpatieRoles();
    /** @var SpatieUser $manager */
    $manager = createRoleUser('Manager', 'manager@example.test');
    $role = Role::create(['name' => 'managers']);
    $staff = Role::create(['name' => 'staff']);
    $manager->assignRole($staff);
    $original = AnsletRoles::find($role->id);
    config([
        'anslet.admins.emails' => [$manager->getAttribute('email')],
        'anslet.role_managers.role' => $staff->name,
        'anslet.role_managers.role_id' => (string) $role->id,
    ]);
    $this->actingAs($manager)->get($this->url)->assertForbidden();
    $manager->assignRole($role);
    $this->get($this->url)->assertOk();
    $role->update(['name' => 'renamed']);
    $this->get($this->url)->assertOk()->assertSee('renamed')->assertDontSee($this->url.'/'.$original->key().'/edit');
    expect(AnsletRoles::find($role->id)->protected)->toBeTrue()
        ->and(AnsletRoles::find($staff->id)->protected)->toBeFalse()
        ->and(fn () => AnsletRoles::update($original, ['display_name' => 'Changed']))->toThrow(AuthorizationException::class)
        ->and(fn () => AnsletRoles::delete($original))->toThrow(AuthorizationException::class)
        ->and(fn () => AnsletRoles::assign($manager, $original))->toThrow(AuthorizationException::class)
        ->and(fn () => AnsletRoles::remove($manager, $original))->toThrow(AuthorizationException::class);

    $manager->removeRole($role);
    $this->get($this->url)->assertForbidden();
});

it('keeps the drivers independent when ids overlap and rejects stale links', /** @throws Throwable */ function () {
    Gate::define('anslet.manage-roles', fn () => true);
    $custom = AnsletRoles::create(['display_name' => 'Custom']);
    AnsletRoles::assign($this->owner, $custom);
    enableSpatieRoles();
    $spatie = Role::create(['name' => 'Spatie']);
    expect($custom->id)->toBe($spatie->id);
    $this->delete($this->url.'/'.$custom->key())->assertNotFound();
    expect(fn () => AnsletRoles::delete($custom))->toThrow(ModelNotFoundException::class)
        ->and(AnsletRoles::all()->sole()->display_name)->toBe('Spatie');
    config(['anslet.roles.driver' => 'custom', 'auth.providers.users.model' => User::class]);
    expect(AnsletRoles::all()->sole()->display_name)->toBe('Custom')
        ->and(AnsletRoles::hasRole($this->owner, $custom))->toBeTrue();
});

it('keeps dashboard access by Spatie id across renames independently of the selected role driver', function () {
    enableSpatieRoles();
    /** @var SpatieUser $admin */
    $admin = createRoleUser('Staff', 'staff@example.test');
    $role = Role::create(['name' => 'admin']);
    $admin->assignRole($role);
    config(['anslet.roles.driver' => 'custom', 'anslet.admins.role_id' => $role->id]);
    $this->actingAs($admin)->get('/ops/support')->assertOk()->assertDontSee($this->url);
    $role->update(['name' => 'support-admin']);
    $this->get('/ops/support')->assertOk();
    $admin->removeRole($role);
    $this->get('/ops/support')->assertForbidden();
});

it('limits Spatie roles and memberships to the active team and leaves global definitions intact', /** @throws Throwable */ function () {
    enableSpatieRoles(teams: true);
    app(PermissionRegistrar::class)->setRoleClass(TeamRole::class);
    Gate::define('anslet.manage-roles', fn () => true);
    setPermissionsTeamId(1);
    $local = AnsletRoles::create(['name' => 'first-team', 'display_name' => 'First team']);
    $global = TeamRole::create(['name' => 'global', 'team_id' => null]);
    $user = createRoleUser('Member', 'member@example.test');
    AnsletRoles::assign($user, AnsletRoles::find($global->id));

    setPermissionsTeamId(2);
    $this->get($this->url)->assertOk()->assertDontSee('first-team')->assertSee('global');
    $this->delete($this->url.'/'.$local->key())->assertNotFound();
    $this->delete($this->url.'/spatie-'.$global->id)->assertForbidden();
    $this->get($this->url.'/spatie-'.$global->id.'/users?membership=members')->assertOk()->assertDontSee('member@example.test');
    expect(AnsletRoles::all()->sole()->users_count)->toBe(0)
        ->and(AnsletRoles::hasRole($user, AnsletRoles::find($global->id)))->toBeFalse();

    setPermissionsTeamId(1);
    expect(AnsletRoles::hasRole($user, AnsletRoles::find($global->id)))->toBeTrue();
});

it('fails clearly for an unknown driver or a host without HasRoles', function () {
    config(['anslet.roles.driver' => 'unknown']);
    expect(fn () => AnsletRoles::all())->toThrow(LogicException::class, 'custom or spatie');
    config(['anslet.roles.driver' => 'spatie']);
    expect(fn () => AnsletRoles::all())->toThrow(LogicException::class, 'HasRoles');
});
