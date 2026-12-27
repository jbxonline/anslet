<?php

use Anslet\Enums\SectionType;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\User;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Auth\User as LaravelUser;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

it('opens a knowledge base at the base URL and its slug, independently of its settings page', /** @throws Throwable */ function () {
    expect(config('anslet.base_url'))->toBe('/anslet');
    $section = Section::add('Knowledge Base', SectionType::KnowledgeBase);
    $old = '/anslet/dashboard/sections/'.$section->id.'/knowledge-base';

    $this->actingAsAdmin()->get('/anslet/dashboard')->assertOk()
        ->assertSee('href="'.url('/anslet/knowledge-base').'"', false)
        ->assertDontSee(url($old))
        ->assertSee(url('/anslet/dashboard/sections/'.$section->id.'/edit'));
    $this->get('/anslet/knowledge-base')->assertOk()
        ->assertSee('action="'.url('/anslet/knowledge-base').'"', false);
    $this->get($old.'?query=password&page=2')->assertRedirect('/anslet/knowledge-base?query=password&page=2');

    $this->put(route('anslet.sections.update', $section), ['name' => 'Knowledge Base', 'slug' => 'guides'])
        ->assertRedirect('/anslet/dashboard');
    $this->get('/anslet/knowledge-base')->assertNotFound();
    $this->get('/anslet/guides')->assertOk()->assertSee('Knowledge base');
    $this->get($old)->assertRedirect('/anslet/guides');
});

it('keeps the dashboard path available when a section is named Dashboard', /** @throws Throwable */ function () {
    $this->actingAsAdmin()->post(route('anslet.sections.store'), [
        'name' => 'Support', 'type' => 'faq', 'slug' => 'dashboard',
    ])->assertSessionHasErrors('slug');
    $section = Section::add('Dashboard', SectionType::Faq);
    $this->get('/anslet/dashboard')->assertOk()->assertSee('Add section');
    $this->get(route('anslet.sections.show', $section))->assertOk()->assertSee('Add FAQ');
});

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

it('does not grant admin access through a catch-all gate callback alone', function () {
    $this->actingAs((new LaravelUser)->forceFill(['id' => 1, 'email' => 'staff@example.test']));
    Gate::before(fn () => true);

    $this->get('/anslet/dashboard')->assertForbidden();
    $this->view('anslet::layout')->assertDontSeeText('Anslet Dashboard');
});

it('uses the admin gate for the dashboard, menu, sections and direct submissions', /** @throws Throwable */ function () {
    $user = (new LaravelUser)->forceFill(['id' => 1, 'email' => 'staff@example.test']);
    $this->actingAs($user);
    $section = Section::add('Questions', SectionType::Faq);
    Gate::define('anslet.admin', fn (LaravelUser $candidate) => $candidate === $user);

    $this->get('/anslet/dashboard')->assertOk()->assertSeeText('Anslet Dashboard');
    $this->get(route('anslet.sections.show', $section))->assertOk()->assertSee('Add FAQ');

    config(['anslet.admins.emails' => [$user->getAttribute('email')]]);
    Gate::define('anslet.admin', fn () => false);
    $this->view('anslet::layout')->assertDontSeeText('Anslet Dashboard');
    $this->get('/anslet/dashboard')->assertForbidden();
    $this->get(route('anslet.sections.show', $section))->assertForbidden();
    $this->post('/anslet/dashboard/sections', ['name' => 'Private', 'type' => 'chat'])->assertForbidden();
    $this->assertDatabaseCount('anslet_sections', 1);
});

it('allows a listed email on a user without Spatie and rechecks on submission', function () {
    $this->actingAsAdmin()->get('/anslet/dashboard')
        ->assertOk()
        ->assertSee('No sections yet')
        ->assertSeeInOrder(['FAQ', 'Knowledge base', 'Documentation', 'Forum', 'Chat', 'System feed'])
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
    $this->get(route('anslet.dashboard'))->assertOk()->assertSeeText('Anslet Dashboard');
    $this->post(route('anslet.sections.store'), ['name' => 'Community', 'type' => 'forum'])
        ->assertRedirect(route('anslet.dashboard'));

    $user->removeRole('support');
    $this->get(route('anslet.dashboard'))->assertForbidden();
    $this->post(route('anslet.sections.store'), ['name' => 'Restricted', 'type' => 'chat'])->assertForbidden();
    $this->assertDatabaseCount('anslet_sections', 1);
});
