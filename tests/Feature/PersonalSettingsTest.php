<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Models\Branding;
use Anslet\Models\Section;
use Anslet\Models\Settings;
use Anslet\Models\UserSettings;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Auth\GenericUser;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    $this->personal = '/customer/help/account/settings';
    $this->member = new GenericUser(['id' => 'user-42', 'email' => 'member@example.test']);
});

it('offers themes to signed-in users without granting dashboard access', function () {
    $this->get($this->personal)->assertRedirect('/sign-in');
    $this->putJson($this->personal, ['theme' => 'ocean'])->assertUnauthorized();
    $this->actingAs($this->member)->get($this->personal)->assertOk()
        ->assertSeeInOrder(['id="account-menu"', 'href="'.url($this->personal).'"', 'aria-current="page"', 'Settings'], false)
        ->assertSeeText('Your theme')->assertSeeText('Only you see this theme.')
        ->assertSee('action="'.url($this->personal).'"', false)->assertSee('name="_token"', false)
        ->assertSee('name="theme" value="default" checked', false)
        ->assertDontSeeText('App settings')->assertDontSeeText('Root redirect')->assertDontSee('/ops/support');
    $this->assertDatabaseCount('anslet_user_settings', 0);
});

it('keeps themes per account across pages and independent of profiles, branding and the root redirect', /** @throws Throwable */ function (string $driver) {
    config(['anslet.profile.driver' => $driver]);
    $faq = Section::add('Help', SectionType::Faq, visibility: SectionVisibility::Public);
    $url = route('anslet.sections.show', $faq);
    $branding = Branding::current()->getAttributes();
    $this->actingAsAdmin()->put($this->personal, ['theme' => 'ocean'])->assertRedirect($this->personal);
    $this->actingAs($this->member)->put($this->personal, [
        'user_id' => '1', 'theme' => 'paper', 'root_redirect_enabled' => 0, 'primary_light' => '#abcdef',
    ])->assertRedirect($this->personal)->assertSessionMissing('errors');
    $this->get($this->personal)->assertOk()->assertSeeText('Theme saved to your account.')
        ->assertSee('name="theme" value="paper" checked', false);
    $this->get($url)->assertOk()->assertSee('data-theme="paper"', false);
    $this->actingAsGuest()->get($url)->assertOk()->assertSee('data-theme="default"', false)
        ->assertDontSee($this->personal);
    $this->actingAsAdmin()->get('/ops/support')->assertOk()->assertSee('data-theme="ocean"', false);
    $this->actingAs($this->member)->get($url)->assertSee('data-theme="paper"', false);
    $this->put($this->personal, ['theme' => 'default'])->assertSessionMissing('errors');
    $this->get($url)->assertSee('data-theme="default"', false);
    $this->assertDatabaseCount('anslet_user_settings', 2);
    $this->assertDatabaseCount('anslet_profiles', 0);
    expect(Branding::current()->getAttributes())->toBe($branding)
        ->and(Settings::current()->root_redirect_enabled)->toBeTrue();
})->with(['host', 'anslet']);

it('saves themes independently while a support profile is being set up', function () {
    config(['anslet.profile.driver' => 'anslet']);
    $this->actingAs($this->member)->putJson($this->personal, ['theme' => 'rose', 'display_name' => 'Draft'])
        ->assertNoContent();
    $this->assertDatabaseCount('anslet_profiles', 0);
    $this->put($this->personal, ['theme' => 'rose', 'section' => 5])->assertRedirect($this->personal.'?section=5');
    $this->put(route('anslet.profile.update'), ['display_name' => 'Sam', 'handle' => 'sam', 'theme' => 'ocean'])
        ->assertRedirect($this->personal);
    $this->get($this->personal)->assertSee('name="theme" value="rose" checked', false)
        ->assertSee('value="Sam"', false)->assertSee('value="sam"', false);
});

it('saves every available theme to one row', function () {
    $this->actingAs($this->member);
    foreach (UserSettings::THEMES as $theme) {
        $this->put($this->personal, ['theme' => $theme])->assertSessionMissing('errors');
        $this->get($this->personal)->assertSee('name="theme" value="'.$theme.'" checked', false);
    }
    $this->assertDatabaseCount('anslet_user_settings', 1);
});

it('preserves the saved theme on validation errors', function () {
    $this->actingAs($this->member)->from($this->personal);
    $this->put($this->personal, ['theme' => 'grove'])->assertSessionMissing('errors');

    foreach (['unknown', ['ocean'], null] as $invalid) {
        $this->put($this->personal, ['theme' => $invalid])->assertSessionHasErrors('theme');
        $this->get($this->personal)->assertSeeText('Choose one of the available themes.')
            ->assertSee('name="theme" value="grove" checked', false);
    }
});
