<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Models\Branding;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    $this->url = '/ops/support/branding';
    $this->details = [
        'app_title' => 'Help & <Support>',
        'primary_light' => '#123456', 'primary_dark' => '#654321',
        'accent_light' => '#0f766e', 'accent_dark' => '#99EECC',
    ];
    $this->png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
    $this->logo = fn () => UploadedFile::fake()->createWithContent('brand.png', $this->png);
});

it('offers branding in the admin menu independently of role management and rechecks access on save', function () {
    $this->get($this->url)->assertRedirect('/sign-in');
    $this->putJson($this->url, $this->details)->assertUnauthorized();

    config(['anslet.role_managers.emails' => ['member@example.test']]);
    $this->actingAs((new User)->forceFill(['id' => 2, 'email' => 'member@example.test']));
    $this->view('anslet::layout')->assertDontSeeText('Branding')->assertDontSee($this->url);
    $this->get($this->url)->assertForbidden();
    $this->put($this->url, $this->details)->assertForbidden();

    config(['anslet.admins.emails' => ['admin@example.test']]);
    $this->actingAs((new User)->forceFill(['id' => 1, 'email' => 'admin@example.test']))->get('/ops/support')->assertOk()
        ->assertSeeInOrder(['id="account-menu"', 'Anslet Dashboard', 'href="'.url($this->url).'"', 'Branding', '</nav>'], false)
        ->assertDontSeeText('Roles');
    $this->get($this->url)->assertOk()->assertSeeInOrder(['href="'.url($this->url).'"', 'aria-current="page"', 'Branding'], false)
        ->assertSee('enctype="multipart/form-data"', false)->assertSee('name="_token"', false)
        ->assertSee('name="logo"', false)->assertSee('value="Anslet"', false)
        ->assertSee('value="#5746dc"', false)->assertSee('value="#b6abff"', false);

    Gate::define('anslet.admin', fn () => false);
    $this->put($this->url, $this->details + ['logo' => ($this->logo)()])->assertForbidden();
    expect(Branding::current()->app_title)->toBe('Anslet')->and(Branding::current()->logo_id)->toBeNull();
});

it('uses the saved identity and theme colours for administrators and public readers', /** @throws Throwable */ function () {
    $section = Section::add('Billing', SectionType::Faq, visibility: SectionVisibility::Public);
    config(['app.name' => 'Host']);
    $this->actingAsAdmin()->put($this->url, $this->details + ['logo' => ($this->logo)()])
        ->assertSessionMissing('errors')->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSeeText('Branding saved.')
        ->assertSee('value="Help &amp; &lt;Support&gt;"', false)->assertSeeText('Remove logo')
        ->assertSeeText('Help & <Support> Dashboard')->assertSeeText('Back to Host');

    $logo = url('/customer/help/account/assets/logo/'.Branding::current()->logo_id);
    $this->actingAsGuest()->get(route('anslet.sections.show', $section))->assertOk()
        ->assertSee('<title>Billing · Help &amp; &lt;Support&gt;</title>', false)
        ->assertSee('src="'.$logo.'"', false)->assertSeeText('Help & <Support>')
        ->assertDontSee('<Support>', false)->assertDontSee($this->url)
        ->assertSee('--primary-light: #123456')->assertSee('--primary-dark: #654321')
        ->assertSee('--accent-light: #0f766e')->assertSee('--accent-dark: #99EECC')
        ->assertDontSee(base64_encode($this->png));
    $this->get($logo)->assertOk()->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertContent($this->png);
});

it('retains, replaces and removes the shared logo without leaving old images accessible', function () {
    $this->actingAsAdmin()->put($this->url, $this->details + ['logo' => ($this->logo)()])->assertSessionMissing('errors');
    $original = route('anslet.branding.logo', Branding::current()->logo_id);
    $this->put($this->url, ['app_title' => 'Help desk', 'logo_data' => 'ignored'] + $this->details)->assertSessionMissing('errors');
    $this->get($original)->assertOk()->assertContent($this->png);

    $this->put($this->url, $this->details + ['logo' => ($this->logo)()])->assertSessionMissing('errors');
    $this->get($original)->assertNotFound();
    $replacement = route('anslet.branding.logo', Branding::current()->logo_id);
    $this->get($replacement)->assertOk();
    $this->put($this->url, $this->details + ['remove_logo' => '1'])->assertSessionMissing('errors');
    $this->get($replacement)->assertNotFound();
    $this->get($this->url)->assertOk()->assertDontSeeText('Remove logo')->assertDontSee($replacement);
    $this->assertDatabaseHas('anslet_branding', ['logo_id' => null, 'logo_type' => null, 'logo_data' => null]);
});

it('rejects invalid colours, titles and logo uploads without changing the saved branding', function () {
    $this->actingAsAdmin()->put($this->url, $this->details + ['logo' => ($this->logo)()])->assertSessionMissing('errors');
    $before = Branding::query()->sole();
    $this->from($this->url);
    foreach ([
        [['app_title' => ' ', 'accent_light' => ['#fff']], ['app_title', 'accent_light']],
        [['app_title' => str_repeat('a', 101), 'primary_light' => '#fff'], ['app_title', 'primary_light']],
        [['primary_dark' => '#112233; background: red', 'accent_dark' => 'blue'], ['primary_dark', 'accent_dark']],
        [['logo' => UploadedFile::fake()->createWithContent('logo.png', '<svg onload="alert(1)"></svg>')], ['logo']],
        [['logo' => ($this->logo)()->size(2049)], ['logo']],
        [['logo' => ($this->logo)(), 'remove_logo' => '1'], ['logo']],
    ] as [$input, $errors]) {
        $this->put($this->url, $input + ['app_title' => 'Draft'] + $this->details)->assertSessionHasErrors($errors);
        $this->get($this->url)->assertOk()->assertSee('aria-invalid="true"', false);
        expect($before->fresh()->toArray())->toBe($before->toArray());
    }
});
