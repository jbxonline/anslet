<?php

use Anslet\Enums\SectionType;
use Anslet\Models\Section;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

it('opens the first visible menu item in display order and follows changes on the next request', /** @throws Throwable */ function () {
    expect(route('anslet.home'))->toBe(url('/anslet'));
    $this->get('/anslet')->assertRedirect('/sign-in');
    $this->actingAsAdmin()->get('/anslet')->assertRedirect('/anslet/dashboard');
    $billing = Section::add('Billing', SectionType::Faq);
    $billing->update(['visibility' => 'hidden']);
    $this->get('/anslet')->assertRedirect('/anslet/dashboard');

    $news = Section::add('News', SectionType::SystemFeed);
    $guides = Section::add('Guides', SectionType::KnowledgeBase);
    $this->get('/anslet')->assertRedirect('/anslet/news');
    $this->get('/anslet/news')->assertOk()->assertSeeText('No updates yet')
        ->assertDontSee('<dialog', false)->assertDontSeeText('Billing')
        ->assertSeeInOrder(['aria-label="Sections"', 'href="'.url('/anslet/news').'"', 'aria-current="page"', 'News', 'Guides', '</nav>'], false);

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
    Section::add('Team only', SectionType::Chat);
    Section::add('Retired', SectionType::Forum)->update(['visibility' => 'hidden']);
    $forum = Section::add('Invited group', SectionType::Forum);
    $user = (new User)->forceFill(['id' => 2, 'name' => 'Ty', 'handle' => 'ty']);
    $this->actingAs($user)->get('/anslet')->assertForbidden();

    Gate::define('anslet.view-section', fn ($user, Section $section) => $section->type === SectionType::Forum);
    $this->get('/anslet')->assertRedirect(route('anslet.sections.show', $forum));
    $page = $this->get('/anslet/invited-group')->assertOk()->assertSee('aria-label="Sections"', false);
    $menu = Str::betweenFirst($page->getContent(), 'aria-label="Sections">', '</nav>');
    expect($menu)->toContain('Invited group')->not->toContain('Private billing', 'Team only', 'Retired');
    $this->get('/anslet/team-only')->assertForbidden();

    Gate::define('anslet.view-section', fn () => false);
    $this->get('/anslet')->assertForbidden();
});
