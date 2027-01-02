<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Http\RootRedirect;
use Anslet\Models\Section;
use Anslet\Models\Settings;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    $this->appSettingsUrl = '/ops/support/settings';
    $this->root = '/customer/help';
});

it('only offers app settings to administrators and rechecks access on save', function () {
    $this->get($this->appSettingsUrl)->assertRedirect('/sign-in');
    $this->putJson($this->appSettingsUrl, ['root_redirect_enabled' => 0])->assertUnauthorized();

    $this->actingAs((new User)->forceFill(['id' => 2, 'email' => 'member@example.test']));
    $this->view('anslet::layout')->assertDontSee($this->appSettingsUrl);
    $this->get($this->appSettingsUrl)->assertForbidden();
    $this->put($this->appSettingsUrl, ['root_redirect_enabled' => 0])->assertForbidden();

    config(['anslet.admins.emails' => ['admin@example.test']]);
    $this->actingAs((new User)->forceFill(['id' => 1, 'email' => 'admin@example.test']))->get('/ops/support')->assertOk()
        ->assertSeeInOrder(['id="account-menu"', 'href="'.route('anslet.personal.edit').'"', 'Settings', 'Anslet Dashboard', 'Branding', '</nav>'], false);
    $this->get(route('anslet.personal.edit'))->assertOk()
        ->assertSeeInOrder(['aria-label="Settings"', 'aria-current="page"', 'Personal', 'href="'.url($this->appSettingsUrl).'"', 'App settings'], false)
        ->assertDontSeeText('Root redirect');
    $this->get($this->appSettingsUrl)->assertOk()
        ->assertSeeInOrder(['Personal', 'href="'.url($this->appSettingsUrl).'"', 'aria-current="page"', 'App settings'], false)
        ->assertSee('action="'.url($this->appSettingsUrl).'"', false)->assertSee('name="_token"', false)
        ->assertSeeText($this->root)->assertSee('value="" selected>First available section', false);

    Gate::define('anslet.admin', fn () => false);
    $this->put($this->appSettingsUrl, ['root_redirect_enabled' => 0])->assertForbidden();
    expect(Settings::current()->root_redirect_enabled)->toBeTrue();
});

it('saves a section independently of its slug or position and can return to display order', /** @throws Throwable */ function () {
    $billing = Section::add('Billing', SectionType::Faq, visibility: SectionVisibility::Public);
    $guides = Section::add('Guides & docs', SectionType::Documentation, visibility: SectionVisibility::Public);
    $home = Section::add('Hub', SectionType::SupportHome, visibility: SectionVisibility::Public);
    $hidden = Section::add('Hidden', SectionType::Forum, visibility: SectionVisibility::Hidden);
    $this->get($this->root)->assertRedirect('/customer/help/hub');

    $page = $this->actingAsAdmin()->get($this->appSettingsUrl)->assertOk();
    $select = Str::betweenFirst($page->getContent(), '<select id="root-redirect-section"', '</select>');
    expect($select)->toContain('Guides &amp; docs')->not->toContain('Hidden');
    $page->assertSeeInOrder(['First available section', 'Hub', 'Billing', 'Guides &amp; docs'], false);
    $this->put($this->appSettingsUrl, ['root_redirect_enabled' => '1', 'root_redirect_section_id' => (string) $guides->id])
        ->assertSessionMissing('errors')->assertRedirect($this->appSettingsUrl);
    $this->get($this->appSettingsUrl)->assertOk()->assertSeeText('Settings saved.')
        ->assertSee('value="'.$guides->id.'" selected>Guides &amp; docs', false);
    $this->actingAsGuest()->get($this->root)->assertRedirect('/customer/help/guides-docs');
    $guides->update(['slug' => 'manual']);
    Section::reorder([$home->id, $guides->id, $billing->id, $hidden->id]);
    $this->get($this->root)->assertRedirect('/customer/help/manual');

    $this->actingAsAdmin()->put($this->appSettingsUrl, ['root_redirect_enabled' => '1', 'root_redirect_section_id' => ''])
        ->assertSessionMissing('errors');
    $this->get($this->root)->assertRedirect('/customer/help/hub');
    $home->update(['visibility' => SectionVisibility::Hidden]);
    $this->get($this->root)->assertRedirect('/customer/help/manual');
});

it('falls back to each visitor’s first available section without leaking the destination', /** @throws Throwable */ function () {
    $public = Section::add('Public', SectionType::Faq, visibility: SectionVisibility::Public);
    $team = Section::add('Team', SectionType::Faq, visibility: SectionVisibility::Registered);
    $this->actingAsAdmin()->put($this->appSettingsUrl, ['root_redirect_enabled' => 1, 'root_redirect_section_id' => $team->id])
        ->assertSessionMissing('errors');
    $this->actingAsGuest()->get($this->root)->assertRedirect('/customer/help/public');
    $this->actingAs((new User)->forceFill(['id' => 2]))->get($this->root)->assertRedirect('/customer/help/team');
    $team->update(['visibility' => SectionVisibility::Hidden]);
    $this->actingAsAdmin()->get($this->root)->assertRedirect('/customer/help/public');
    $this->get($this->appSettingsUrl)->assertOk()->assertSeeText('The saved section is unavailable.');
    $team->delete();
    $this->get($this->root)->assertRedirect('/customer/help/public');
    $public->update(['visibility' => SectionVisibility::Hidden]);
    $this->get($this->root)->assertRedirect('/ops/support');
    $this->actingAsGuest()->get($this->root)->assertRedirect('/sign-in');
});

it('distinguishes sections with the same name by their paths', /** @throws Throwable */ function () {
    Section::add('Guides', SectionType::Documentation, 'user-guides');
    Section::add('Guides', SectionType::Documentation, 'admin-guides');

    $this->actingAsAdmin()->get($this->appSettingsUrl)->assertOk()
        ->assertSeeTextInOrder(['First available section', 'Guides · /customer/help/user-guides', 'Guides · /customer/help/admin-guides']);
});

it('rejects invalid choices without changing the saved redirect', /** @throws Throwable */ function () {
    $hidden = Section::add('Hidden', SectionType::Faq, visibility: SectionVisibility::Hidden);
    $this->actingAsAdmin()->from($this->appSettingsUrl);
    $this->put($this->appSettingsUrl, ['root_redirect_enabled' => 'maybe'])->assertSessionHasErrors('root_redirect_enabled');
    foreach ([$hidden->id, 999, ['x'], 'https://example.test'] as $target) {
        $this->put($this->appSettingsUrl, ['root_redirect_enabled' => 1, 'root_redirect_section_id' => $target])
            ->assertSessionHasErrors('root_redirect_section_id');
        $this->get($this->appSettingsUrl)->assertOk()->assertSee('id="root-redirect-section-id-error"', false)
            ->assertSee('aria-invalid="true"', false);
    }
    expect(Settings::current()->root_redirect_enabled)->toBeTrue()
        ->and(Settings::current()->root_redirect_section_id)->toBeNull();
});

it('leaves the root unmatched when disabled and restores the saved choice when enabled', /** @throws Throwable */ function (bool $cached) {
    Section::add('Billing', SectionType::Faq, visibility: SectionVisibility::Public);
    $team = Section::add('Team', SectionType::Faq, visibility: SectionVisibility::Public);
    if ($cached) {
        Route::setCompiledRoutes(Route::getRoutes()->compile());
    }
    expect(route(RootRedirect::NAME))->toBe(url($this->root));
    $this->actingAsAdmin()->put($this->appSettingsUrl, ['root_redirect_enabled' => 1, 'root_redirect_section_id' => $team->id])
        ->assertSessionMissing('errors');
    $this->get($this->root)->assertRedirect('/customer/help/team');
    $this->put($this->appSettingsUrl, ['root_redirect_enabled' => '0'])->assertRedirect($this->appSettingsUrl);
    $this->get($this->root)->assertNotFound();
    $this->actingAsGuest()->get($this->root)->assertNotFound();
    $this->get('/customer/help/team')->assertOk();
    $this->actingAsAdmin()->get($this->appSettingsUrl)->assertOk()->assertSee('value="'.$team->id.'" selected>Team', false);
    $this->put($this->appSettingsUrl, ['root_redirect_enabled' => '1', 'root_redirect_section_id' => $team->id])
        ->assertSessionMissing('errors');
    $this->get($this->root)->assertRedirect('/customer/help/team');
})->with([false, true]);

it('leaves the disabled root to the host application', function (bool $cached) {
    Route::get($this->root, fn () => 'Custom help centre')->name('host.help');
    if ($cached) {
        Route::setCompiledRoutes(Route::getRoutes()->compile());
    }
    $this->actingAsAdmin()->put($this->appSettingsUrl, ['root_redirect_enabled' => '0'])->assertSessionMissing('errors');
    $this->actingAsGuest()->get($this->root)->assertOk()->assertContent('Custom help centre');
    expect(Route::currentRouteName())->toBe('host.help')
        ->and(Route::has(RootRedirect::NAME))->toBeFalse();
})->with([false, true]);

it('lets Laravel fall through to the host fallback when the redirect is turned off', function (bool $cached) {
    Route::fallback(fn () => 'Host fallback')->name('host.fallback');
    if ($cached) {
        Route::setCompiledRoutes(Route::getRoutes()->compile());
    }
    $this->actingAsAdmin()->put($this->appSettingsUrl, ['root_redirect_enabled' => 0])->assertSessionMissing('errors');
    $this->get($this->root)->assertContent('Host fallback');
    expect(Route::has(RootRedirect::NAME))->toBeFalse();

    $this->put($this->appSettingsUrl, ['root_redirect_enabled' => 1])->assertSessionMissing('errors');
    $this->get($this->root)->assertRedirect('/ops/support');
    $this->put($this->appSettingsUrl, ['root_redirect_enabled' => 0])->assertSessionMissing('errors');
    $this->get($this->root)->assertContent('Host fallback');
    expect(Route::currentRouteName())->toBe('host.fallback');
})->with([false, true]);
