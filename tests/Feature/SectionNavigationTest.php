<?php

use Anslet\Enums\SectionNavigation;
use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Http\RootRedirect;
use Anslet\Models\Section;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

it('preserves existing URLs, audiences and navigation defaults on upgrade', function () {
    $migration = require __DIR__.'/../../database/migrations/2026_12_29_000001_add_section_navigation_and_prefix.php';
    $migration->down();
    DB::table('anslet_sections')->insert([
        ['name' => 'Manual', 'slug' => 'guides', 'type' => 'documentation', 'visibility' => 'public'],
        ['name' => 'Help', 'slug' => 'faq', 'type' => 'faq', 'visibility' => 'registered'],
    ]);
    $migration->up();

    $manual = Section::query()->where('slug', 'guides')->sole();
    $faq = Section::query()->where('slug', 'faq')->sole();
    expect($manual->prefix)->toBeNull()->and($faq->prefix)->toBeNull()
        ->and($manual->show_in_navigation)->toBeTrue()->and($faq->show_in_navigation)->toBeTrue()
        ->and($manual->navigation)->toBe(SectionNavigation::Collapsed)
        ->and($faq->navigation)->toBe(SectionNavigation::Full);
    $this->get('/anslet/guides')->assertOk()->assertSee('data-navigation="collapsed"', false);
    $this->get('/anslet/faq')->assertRedirect('/sign-in');
});

it('copies the existing menu listing to desktop once on upgrade', function () {
    $migration = require __DIR__.'/../../database/migrations/2027_01_01_000004_add_section_desktop_navigation.php';
    $migration->down();
    DB::table('anslet_sections')->insert([
        ['name' => 'Manual', 'slug' => 'manual', 'type' => 'documentation', 'show_in_navigation' => false],
        ['name' => 'Help', 'slug' => 'help', 'type' => 'faq', 'show_in_navigation' => true],
    ]);
    $migration->up();

    $manual = Section::query()->where('slug', 'manual')->sole();
    $manual->update(['show_in_navigation' => true]);
    expect($manual->refresh()->show_on_desktop)->toBeFalse()
        ->and(Section::query()->where('slug', 'help')->sole()->show_on_desktop)->toBeTrue();
});

it('saves web and desktop switches independently and leaves mobile disabled', function () {
    $this->actingAsAdmin()->get(route('anslet.dashboard'))->assertOk()
        ->assertSeeTextInOrder(['Section slug', 'Edit section prefix', 'Show on web', 'Show on desktop', 'Show on mobile', 'Coming soon', 'web only', 'Full', 'Collapsed', 'Hidden'])
        ->assertSee('role="switch" disabled', false);
    $details = ['name' => 'News', 'slug' => 'news', 'type' => 'channel'];
    $this->post(route('anslet.sections.store'), $details + ['show_in_navigation' => 1, 'show_on_desktop' => 0])
        ->assertSessionMissing('errors');
    $section = Section::query()->sole();
    expect($section->show_in_navigation)->toBeTrue()->and($section->show_on_desktop)->toBeFalse();
    $this->get(route('anslet.sections.edit', $section))->assertOk()
        ->assertSee('name="show_in_navigation" value="1" checked', false)
        ->assertDontSee('name="show_on_desktop" value="1" checked', false);

    $update = route('anslet.sections.update', $section);
    $this->put($update, $details + ['show_in_navigation' => 0, 'show_on_desktop' => 1])->assertSessionMissing('errors');
    $this->put($update, $details + ['show_on_desktop' => 'maybe'])->assertSessionHasErrors('show_on_desktop');
    expect($section->refresh()->show_in_navigation)->toBeFalse()->and($section->show_on_desktop)->toBeTrue();
});

it('keeps menu listings independent of section access for guests, members and admins', /** @throws Throwable */ function () {
    $this->actingAsAdmin();
    Section::add('Start', SectionType::SupportHome, visibility: SectionVisibility::Public);
    foreach (['faq' => 'Answers', 'channel' => 'News'] as $type => $name) {
        $this->post(route('anslet.sections.store'), [
            'type' => $type, 'name' => $name, 'show_in_navigation' => 0, 'visibility' => 'public',
        ])->assertSessionMissing('errors');
    }
    $section = Section::query()->where('slug', 'answers')->sole();
    expect($section->show_in_navigation)->toBeFalse()->and($section->navigation)->toBe(SectionNavigation::Full);

    $page = $this->get('/anslet/start')->assertOk()->getContent();
    $menu = Str::betweenFirst($page, 'aria-label="Sections">', '</nav>');
    expect(substr_count($menu, 'class="unlisted"'))->toBe(2)
        ->and($menu)->toContain('Answers', 'News');

    $this->actingAsGuest();
    foreach ([null, (new User)->forceFill(['id' => 2, 'handle' => 'reader', 'name' => 'Reader'])] as $reader) {
        if ($reader) {
            $this->actingAs($reader);
        }
        $page = $this->get('/anslet/start')->assertOk()->assertSeeText('Answers')->getContent();
        $menu = Str::betweenFirst($page, 'aria-label="Sections">', '</nav>');
        expect($menu)->toContain('id="section-list"', 'Start')->not->toContain('Answers', 'News', 'channel-list');
        $this->get('/anslet/answers')->assertOk();
        $this->get('/anslet/news')->assertOk();
    }
    $section->update(['visibility' => SectionVisibility::Private]);
    $this->get('/anslet/answers')->assertForbidden();
    $this->actingAsGuest()->get('/anslet/answers')->assertRedirect('/sign-in');
});

it('chooses the section menu layout independently of the documentation tree and dashboard', /** @throws Throwable */ function () {
    $this->actingAsAdmin();
    $docs = Section::add('Docs', SectionType::Documentation, visibility: SectionVisibility::Public);
    $other = Section::add('Support', SectionType::Faq, visibility: SectionVisibility::Public);
    $this->get('/anslet/docs')->assertOk()->assertSee('data-navigation="collapsed"', false)
        ->assertSee('title="Support"', false)->assertSee('class="docs-menu"', false);
    $this->get(route('anslet.sections.edit', $docs))->assertSee('value="collapsed" selected', false)
        ->assertSee('data-navigation="full"', false);

    foreach ([$docs, $other] as $section) {
        $update = route('anslet.sections.update', $section);
        $details = ['name' => $section->name, 'slug' => $section->slug];
        foreach (['full', 'collapsed', 'hidden'] as $mode) {
            $this->put($update, $details + ['navigation' => $mode])->assertSessionMissing('errors');
            $page = $this->get(route('anslet.sections.show', $section))->assertOk()
                ->assertSee('data-navigation="'.$mode.'"', false);
            if ($mode === 'hidden') {
                $page->assertDontSee('aria-label="Sections"', false);
            } else {
                $page->assertSee('aria-label="Sections"', false);
            }
            if ($section->is($docs)) {
                $page->assertSee('class="docs-menu"', false);
            }
        }
        $this->get($update.'/edit')->assertOk()->assertSee('aria-label="Sections"', false);
        $this->put($update, $details + ['navigation' => 'invalid', 'show_in_navigation' => 'maybe'])
            ->assertSessionHasErrors(['navigation', 'show_in_navigation']);
        expect($section->refresh()->navigation)->toBe(SectionNavigation::Hidden)
            ->and($section->show_in_navigation)->toBeTrue();
    }
    $this->actingAsGuest()->get('/anslet/docs')->assertOk()->assertDontSee('aria-label="Sections"', false)
        ->assertSee('class="docs-menu"', false);
});

it('opens the first visible menu item in display order and follows changes on the next request', /** @throws Throwable */ function () {
    expect(route(RootRedirect::NAME))->toBe(url('/anslet'));
    $this->get('/anslet')->assertRedirect('/sign-in');
    $this->actingAsAdmin()->get('/anslet')->assertRedirect('/anslet/dashboard');
    $this->get('/anslet/dashboard')->assertOk()->assertSeeInOrder([
        'aria-label="Sections"', '<hr>', 'href="'.route('anslet.dashboard').'"', 'aria-current="page"', 'Dashboard', '</nav>',
    ], false);
    $billing = Section::add('Billing', SectionType::Faq);
    $billing->update(['visibility' => 'hidden']);
    $this->get('/anslet')->assertRedirect('/anslet/dashboard');

    $news = Section::add('News', SectionType::Channel);
    $news->channelSettings->update(['posting' => 'nobody', 'allow_system' => true, 'publishing_key' => 'news']);
    $guides = Section::add('Guides', SectionType::KnowledgeBase);
    $this->get('/anslet')->assertRedirect('/anslet/news');
    $this->get('/anslet/news')->assertOk()->assertSeeText('No updates yet')
        ->assertDontSee('<dialog', false)->assertDontSeeText('Billing')
        ->assertSeeInOrder([
            'aria-label="Sections"', '<details id="section-list"', 'data-key="anslet.sections./anslet/"', '<summary', 'Sections', 'Guides', '</details>',
            '<details id="channel-list"', 'data-key="anslet.channels./anslet/"', '<summary', 'Channels', 'href="'.url('/anslet/news').'"', 'aria-current="page"', 'News', '</details>',
            '<hr>', 'href="'.route('anslet.dashboard').'"', 'Dashboard', '</nav>',
        ], false);

    $news->update(['position' => 1]);
    $guides->update(['name' => 'Manual', 'slug' => 'manual']);
    $this->get('/anslet')->assertRedirect('/anslet/manual');
    $this->get('/anslet/news')->assertSeeInOrder(['aria-label="Sections"', 'Manual', 'News', '</nav>'], false)
        ->assertDontSeeText('Guides');
    $billing->update(['visibility' => 'registered']);
    $this->get('/anslet')->assertRedirect('/anslet/billing');

    $news->update(['visibility' => 'hidden']);
    $this->get('/anslet/news')->assertOk();
    $this->get('/anslet/billing')->assertOk()->assertDontSeeText('News');
});

it('uses the same section permissions for the menu, home and direct links', /** @throws Throwable */ function () {
    Section::add('Private billing', SectionType::Faq);
    Section::add('Team only', SectionType::Channel);
    Section::add('Retired', SectionType::Forum)->update(['visibility' => 'hidden']);
    $forum = Section::add('Invited group', SectionType::Forum);
    $user = (new User)->forceFill(['id' => 2, 'name' => 'Ty', 'handle' => 'ty']);
    $this->actingAs($user)->get('/anslet')->assertForbidden();

    Gate::define('anslet.view-section', fn ($user, Section $section) => $section->type === SectionType::Forum);
    $this->get('/anslet')->assertRedirect(route('anslet.sections.show', $forum));
    $page = $this->get('/anslet/invited-group')->assertOk()->assertSee('aria-label="Sections"', false);
    $menu = Str::betweenFirst($page->getContent(), 'aria-label="Sections">', '</nav>');
    expect($menu)->toContain('Invited group')->not->toContain('Private billing', 'Team only', 'Retired', '<hr>', route('anslet.dashboard'));
    $this->get('/anslet/team-only')->assertForbidden();

    Gate::define('anslet.view-section', fn () => false);
    $this->get('/anslet')->assertForbidden();
});
