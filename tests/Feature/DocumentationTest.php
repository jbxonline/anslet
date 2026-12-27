<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

pest()->use(WithCustomPath::class);

beforeEach(/** @throws Throwable */ function () {
    $this->docs = Section::add('Docs', SectionType::Documentation, visibility: SectionVisibility::Public);
    $this->url = '/customer/help/docs';
    $this->manage = $this->url.'/articles';
    $this->page = ['title' => 'Change plan', 'folder' => 'account/billing', 'markdown' => 'Choose **annual** billing.', 'published' => 1];
    $this->actingAsAdmin();
});

it('opens the first published page and shows its branch in the ordered section menu', /** @throws Throwable */ function () {
    $faq = Section::add('FAQs', SectionType::Faq, visibility: SectionVisibility::Public);
    $kb = Section::add('Guides', SectionType::KnowledgeBase, visibility: SectionVisibility::Public);
    Section::reorder([$faq->id, $this->docs->id, $kb->id]);
    $this->get($this->url)->assertOk()->assertSeeText('No articles yet')->assertSeeText('New article');
    $this->post($this->manage, $this->page)->assertRedirect($this->url.'/read/account/billing/change-plan');
    $this->post($this->manage, ['title' => 'Close account', 'folder' => 'profile'] + $this->page);

    $this->get($this->url)->assertOk()->assertSeeText('Manage articles')->assertSeeText('Edit article')
        ->assertSeeInOrder(['title="FAQs"', 'title="Docs"', 'title="Guides"', 'class="docs-menu"', 'action="'.url($this->url).'"',
            'Search Docs', 'Account', 'Billing', '/read/account/billing/change-plan', 'aria-current="page"', 'Change plan',
            'Profile', 'Close account', '<main', '<strong>annual</strong>'], false);
    $this->get($this->url.'/browse/account')->assertOk()->assertSee('<strong>annual</strong>', false);
    $this->get($this->url.'/browse/unknown')->assertNotFound();
    $this->get($this->url.'/account/billing/change-plan.md')->assertRedirect($this->url.'/read/account/billing/change-plan');
    $this->get(route('anslet.sections.show', $kb))->assertOk()->assertDontSee('class="docs-menu"', false)
        ->assertSee('aria-label="Knowledge base"', false);
    $this->put(route('anslet.sections.update', $this->docs), ['type' => 'faq', 'name' => 'Docs', 'slug' => 'docs'])
        ->assertSessionHasErrors('type');
});

it('prefers introductions and renders the selected document with working relative links', function () {
    $this->post($this->manage, $this->page);
    $this->post($this->manage, ['title' => 'Payments', 'overview' => 1, 'markdown' => '[See plans](change-plan.md)'] + $this->page)
        ->assertRedirect($this->url.'/browse/account/billing');
    $this->post($this->manage, ['title' => 'Welcome', 'folder' => '', 'overview' => 1, 'markdown' => 'Read this first.'] + $this->page)
        ->assertRedirect($this->url);
    $this->actingAsGuest()->get($this->url)->assertOk()->assertSeeText('Read this first.')
        ->assertDontSeeText('Manage articles')->assertDontSeeText('Edit article');
    $this->get($this->url.'/browse/account/billing')->assertOk()
        ->assertSee('href="'.url($this->url).'/read/account/billing/change-plan">See plans</a>', false)
        ->assertDontSee('Read this first.');
    $html = $this->get($this->url.'/read/account/billing/change-plan')->assertOk()->getContent();
    $tree = Str::betweenFirst($html, 'class="docs-tree">', '</nav>');
    expect(preg_match_all('/<details\s+open\b/', $tree))->toBe(2)
        ->and(substr_count($tree, 'aria-current="page"'))->toBe(1)
        ->and(Str::after($html, '<main'))->toContain('<strong>annual</strong>')->not->toContain('Read this first.');
});

it('scopes the tree and Scout results to live publications in this section', /** @throws Throwable */ function () {
    $other = Section::add('Other docs', SectionType::Documentation, visibility: SectionVisibility::Public);
    $home = Section::add('Home', SectionType::SupportHome, visibility: SectionVisibility::Public);
    $this->post(route('anslet.articles.store', $other), ['title' => 'Other article'] + $this->page);
    $this->post($this->manage, ['title' => 'Draft article', 'folder' => 'unreleased', 'published' => 0] + $this->page);
    $this->post($this->manage, ['title' => 'Scheduled article', 'folder' => 'future'] + $this->page);
    KnowledgeBaseArticle::query()->where('slug', 'scheduled-article')->update(['publish_date' => '2999-01-01']);
    $this->post($this->manage, $this->page);
    $published = KnowledgeBaseArticle::query()->where('slug', 'change-plan')->sole();
    $this->get(route('anslet.sections.edit', $home))->assertOk()->assertSee('article:'.$published->id);
    $this->get(route('anslet.articles.edit', [$other, $published]))->assertNotFound();
    $this->actingAsGuest();
    foreach ([$this->url, $this->url.'?query=annual', $this->url.'/read/account/billing/change-plan'] as $path) {
        $this->get($path)->assertOk()->assertSeeText('Change plan')->assertDontSeeText('Other article')
            ->assertDontSeeText('Unreleased')->assertDontSeeText('Future')->assertDontSeeText('Scheduled article')->assertDontSeeText('Draft article');
    }
    $this->get($this->url.'/read/account/billing/other-article')->assertNotFound();
    $this->get($this->url.'/browse/future')->assertNotFound();
    $this->get($this->url.'?query=missing')->assertOk()->assertSeeText('No matching articles')->assertDontSeeText('Change plan');
    $this->get('/customer/help/home?query=annual')->assertOk()->assertSeeText('Change plan')->assertSeeText('Other article');

    Gate::define('anslet.read-section', fn ($user = null) => false);
    $this->get($this->url.'/read/account/billing/change-plan')->assertRedirect('/sign-in');
    $this->get('/customer/help/home?query=annual')->assertDontSeeText('Change plan');
    $this->actingAsAdmin()->put(route('anslet.articles.update', [$this->docs, $published]), ['published' => 0] + $this->page)
        ->assertRedirect($this->manage);
    $this->get($this->url)->assertSeeText('No articles yet')->assertDontSeeText('Billing');
    $this->get($this->url.'/browse/account')->assertNotFound();
});

it('paginates section search in the sidebar and validates the query', function () {
    foreach (range(1, 16) as $i) {
        $this->post($this->manage, ['title' => "Plan $i"] + $this->page)->assertSessionMissing('errors');
    }
    $this->get($this->url.'?query=annual')->assertOk()->assertSeeInOrder(['Search results', 'Page 1 of 2', 'query=annual', '<main'], false);
    $this->get($this->url.'?query=annual&page=2')->assertOk()->assertSeeText('Page 2 of 2');
    $this->get($this->url.'?query=annual&page=3')->assertOk()->assertSeeText('Go to the first page');
    $this->get($this->url.'?query[]=invalid')->assertSessionHasErrors('query');
});
