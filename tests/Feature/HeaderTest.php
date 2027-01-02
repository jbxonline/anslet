<?php

use Anslet\Enums\SectionType;
use Anslet\Models\Faq;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    config(['anslet.profile.driver' => 'host']);
});

it('shows the signed-in account, personal settings, display modes and host links in the avatar menu', function () {
    config(['app.name' => 'Example & Co', 'anslet.admins.emails' => ['sam@example.test']]);
    $user = new GenericUser([
        'id' => 1, 'name' => 'Sam Jones', 'email' => 'sam@example.test', 'avatar_url' => '/avatars/sam.jpg',
    ]);

    $response = $this->actingAs($user)->get('/ops/support')->assertOk()
        ->assertSee('aria-label="Open account menu"', false)
        ->assertSee('src="/avatars/sam.jpg"', false)
        ->assertSeeInOrder([
            'id="account-menu"', 'Sam Jones', 'sam@example.test', 'href="'.url('/profile').'"', 'Profile',
            'href="'.route('anslet.personal.edit').'"', 'Settings', 'Display mode', 'Light', 'Dark', 'System',
            'href="'.url('/ops/support').'"', 'Anslet Dashboard',
            'href="'.url('/').'"', 'Back to Example &amp; Co',
        ], false);

    expect(Str::before($response->getContent(), 'id="account-menu"'))->not->toContain('Sam Jones', 'sam@example.test');
});

it('shows the Roles link only in the account menu for administrators who manage roles', function () {
    config([
        'anslet.admins.emails' => ['sam@example.test'],
        'anslet.role_managers.emails' => ['sam@example.test'],
    ]);
    $user = new GenericUser(['id' => 1, 'email' => 'sam@example.test']);
    $link = 'href="'.route('anslet.roles.index').'"';

    $page = $this->actingAs($user)->get('/ops/support')->assertOk()
        ->assertSeeInOrder(['id="account-menu"', 'Anslet Dashboard', $link, 'Roles', '</nav>'], false);

    expect(Str::after($page->getContent(), '</header>'))->not->toContain($link);
});

it('accepts host paths and absolute URLs and supports a public avatar method', function () {
    config([
        'anslet.header.profile_url' => '/account/profile',
        'anslet.header.back_url' => 'https://example.test/workspace',
        'anslet.admins.emails' => ['admin@example.test'],
    ]);
    $user = new class extends User
    {
        public function avatarUrl(): string
        {
            return '/account/profile/avatar';
        }
    };

    $user->forceFill(['id' => 1, 'email' => 'admin@example.test']);
    $this->actingAs($user)->get('/ops/support')->assertOk()
        ->assertSee('src="/account/profile/avatar"', false)
        ->assertSee('href="'.url('/account/profile').'"', false)
        ->assertSee('href="https://example.test/workspace"', false);
});

it('falls back to initials and keeps the dashboard out of the menu for non-admins', function () {
    config(['anslet.role_managers.emails' => ['jo@example.test']]);
    $user = new GenericUser([
        'id' => 2, 'name' => 'Jo Smith', 'email' => 'jo@example.test', 'avatar_url' => 'javascript:bad()',
    ]);

    $this->actingAs($user);
    $this->view('anslet::layout')
        ->assertSeeText('JS')->assertDontSee('<img', false)->assertDontSee('javascript:')
        ->assertSeeText('Profile')->assertDontSeeText('Anslet Dashboard')->assertDontSee(url('/ops/support'));
    $this->get('/ops/support')->assertForbidden();
});

it('starts the breadcrumb at the section or roles list', /** @throws Throwable */ function () {
    config(['anslet.admins.emails' => ['admin@example.test']]);
    $this->actingAs((new User)->forceFill(['id' => 1, 'email' => 'admin@example.test']));
    Gate::define('anslet.manage-roles', fn () => true);
    $section = Section::add('Billing', SectionType::Faq);
    /** @var Faq $faq */
    $faq = $section->faqs()->save(new Faq(['question' => 'What is due?', 'answer' => 'Nothing.']));

    foreach ([
        route('anslet.sections.show', $section) => 'Billing',
        route('anslet.sections.edit', $section) => 'Billing',
        route('anslet.faqs.create', $section) => 'Billing',
        route('anslet.faqs.delete', [$section, $faq]) => 'Billing',
        route('anslet.roles.create') => 'Roles',
    ] as $url => $first) {
        $page = $this->get($url)->assertOk()->assertSeeText('Anslet Dashboard');
        $trail = Str::betweenFirst($page->getContent(), 'aria-label="Breadcrumb">', '</nav>');
        expect(trim(strip_tags($trail)))->toBe($first);
    }
});
