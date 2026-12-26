<?php

use Anslet\Tests\Fixtures\User;
use Illuminate\Auth\GenericUser;
use Spatie\Permission\Models\Role;

it('uses the host sign-in for guests', function () {
    $this->get('/anslet/dashboard')->assertRedirect('/sign-in');
    $this->postJson('/anslet/dashboard/sections')->assertUnauthorized();
});

it('denies access by default and ignores client-supplied privileges', function () {
    $this->actingAs(new GenericUser(['id' => 1, 'email' => 'user@example.test']));

    $this->get('/anslet/dashboard')->assertForbidden();
    $this->post('/anslet/dashboard/sections', [
        'name' => 'Private',
        'type' => 'chat',
        'admin' => true,
        'email' => 'admin@example.test',
    ])->assertForbidden();
    $this->assertDatabaseCount('anslet_sections', 0);
});

it('allows a listed email on a user without Spatie and rechecks on submission', function () {
    $this->actingAsAdmin()->get('/anslet/dashboard')
        ->assertOk()
        ->assertSee('No sections yet')
        ->assertSeeInOrder(['FAQ', 'Knowledge base', 'Forum', 'Chat', 'System feed'])
        ->assertSee('name="_token"', false);

    config(['anslet.admins.emails' => ['other@example.test'], 'anslet.admins.role' => 'support']);

    $this->post(route('anslet.sections.store'), ['name' => 'Billing', 'type' => 'faq'])->assertForbidden();
    $this->get(route('anslet.dashboard'))->assertForbidden();
    $this->assertDatabaseCount('anslet_sections', 0);
});

it('respects the host verification requirement when granting access by email', function () {
    config(['anslet.admins.emails' => ['staff@example.test']]);

    $user = (new User)->forceFill(['email' => 'staff@example.test']);
    $this->actingAs($user)->get(route('anslet.dashboard'))->assertForbidden();

    $user->setAttribute('email_verified_at', now());
    $this->get(route('anslet.dashboard'))->assertOk();
});

it('allows a Spatie role independently of the email list until revoked', function () {
    config([
        'auth.providers.users.model' => User::class,
        'anslet.admins.emails' => ['other@example.test'],
        'anslet.admins.role' => 'support',
    ]);
    $this->loadLaravelMigrations();
    (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();

    $user = User::query()->forceCreate(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'unused']);
    $this->actingAs($user)->get(route('anslet.dashboard'))->assertForbidden();

    $user->assignRole(Role::create(['name' => 'support']));
    $this->get(route('anslet.dashboard'))->assertOk();
    $this->post(route('anslet.sections.store'), ['name' => 'Community', 'type' => 'forum'])
        ->assertRedirect(route('anslet.dashboard'));

    $user->removeRole('support');
    $this->get(route('anslet.dashboard'))->assertForbidden();
    $this->post(route('anslet.sections.store'), ['name' => 'Restricted', 'type' => 'chat'])->assertForbidden();
    $this->assertDatabaseCount('anslet_sections', 1);
});
