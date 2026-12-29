<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Models\Faq;
use Anslet\Models\Section;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;

beforeEach(function () {
    View::addLocation(__DIR__.'/../Fixtures/views');
    config(['anslet.layouts' => [
        'website' => ['name' => 'Main website', 'component' => 'layouts.website'],
    ]]);
});

it('leaves pre-existing reader pages standalone when upgrading', function () {
    $migration = require __DIR__.'/../../database/migrations/2026_12_29_000002_add_section_layout.php';
    $migration->down();
    DB::table('anslet_sections')->insert(['name' => 'Help', 'slug' => 'help', 'type' => 'faq', 'visibility' => 'public']);
    $migration->up();

    expect(Section::query()->where('slug', 'help')->sole()->layout)->toBeNull();
    $this->get('/anslet/help')->assertOk()->assertSee('class="section-menu"', false)->assertDontSeeText('Acme website');
});

it('offers registered layouts on creation and editing and restores the standalone menu', function () {
    $this->actingAsAdmin()->get(route('anslet.dashboard'))->assertOk()
        ->assertSeeTextInOrder(['Page layout', 'Anslet (default)', 'Main website']);
    $this->post(route('anslet.sections.store'), [
        'type' => 'documentation', 'name' => 'Docs', 'layout' => 'website', 'prefix' => '', 'navigation' => 'full',
    ])->assertSessionMissing('errors');
    $docs = Section::query()->where('slug', 'docs')->sole();
    expect($docs->layout)->toBe('website');
    $edit = route('anslet.sections.edit', $docs);
    $update = route('anslet.sections.update', $docs);
    $this->get($edit)->assertOk()->assertSee('value="website" selected', false)->assertDontSeeText('Acme website');
    $this->get('/docs')->assertOk()->assertSeeText('Acme website')->assertDontSee('class="section-menu"', false);
    $input = ['name' => 'Manual', 'slug' => 'docs'];
    $this->put($update, $input)->assertSessionMissing('errors');
    expect($docs->refresh()->layout)->toBe('website');
    $this->put($update, $input + ['layout' => ''])->assertSessionMissing('errors');
    expect($docs->refresh()->layout)->toBeNull();
    $this->get('/docs')->assertOk()->assertSee('data-navigation="full"', false)
        ->assertSee('class="section-menu"', false)->assertDontSeeText('Acme website');
});

it('keeps layout choices separate across sections and preserves a valid choice after form errors', /** @throws Throwable */ function () {
    config(['anslet.layouts.app' => ['name' => 'Workspace', 'component' => 'layouts.workspace']]);
    $docs = Section::add('Docs', SectionType::Documentation, visibility: SectionVisibility::Public, layout: 'website');
    $kb = Section::add('Guides', SectionType::KnowledgeBase, visibility: SectionVisibility::Public);
    $edit = route('anslet.sections.edit', $kb);
    $update = route('anslet.sections.update', $kb);
    $this->actingAsAdmin()->from($edit)->put($update, ['name' => '', 'slug' => 'guides', 'layout' => 'app'])
        ->assertSessionHasErrors('name');
    $this->get($edit)->assertSee('value="app" selected', false);
    expect($kb->refresh()->layout)->toBeNull();
    $this->put($update, ['name' => 'Guides', 'slug' => 'guides', 'layout' => 'app'])->assertSessionMissing('errors');
    $this->actingAsGuest()->get(route('anslet.sections.show', $kb))->assertOk()
        ->assertSee('<title>Guides | Workspace</title>', false)->assertSeeText('Acme workspace')
        ->assertSeeText('No articles yet')->assertDontSeeText('Acme website');
    $this->get(route('anslet.sections.show', $docs))->assertOk()
        ->assertSeeText('Acme website')->assertDontSeeText('Acme workspace');
});

it('only resolves registered keys and falls back when the host removes a layout', /** @throws Throwable */ function () {
    $section = Section::add('Answers', SectionType::Faq, visibility: SectionVisibility::Public, layout: 'website');
    $url = route('anslet.sections.show', $section);
    $update = route('anslet.sections.update', $section);
    $this->actingAsAdmin();
    foreach (['layouts.website', 'website.component', 'unknown', ['website']] as $invalid) {
        $this->put($update, ['name' => 'Changed', 'slug' => 'answers', 'layout' => $invalid])
            ->assertSessionHasErrors('layout');
    }
    expect($section->refresh()->name)->toBe('Answers')->and($section->layout)->toBe('website');
    $this->get($url)->assertOk()->assertSeeText('Acme website');
    config(['anslet.layouts.website.component' => 'layouts.removed']);
    $this->get($url)->assertOk()->assertSeeText('Add FAQ')->assertDontSeeText('Acme website');
    $this->get(route('anslet.dashboard'))->assertOk()->assertDontSeeText('Page layout');
    $this->post(route('anslet.sections.store'), ['name' => 'More', 'type' => 'faq', 'layout' => 'website'])
        ->assertSessionHasErrors('layout');
    config(['anslet.layouts' => []]);
    $this->get(route('anslet.dashboard'))->assertOk()->assertDontSeeText('Page layout');
    $this->get(route('anslet.sections.edit', $section))->assertOk()->assertDontSee('name="layout"', false);
    $this->actingAsGuest()->get($url)->assertOk()->assertSee('data-navigation="full"', false);
});

it('clears the layout when switching to a section without host layouts', /** @throws Throwable */ function () {
    $faq = Section::add('Answers', SectionType::Faq, layout: 'website');
    $this->actingAsAdmin()->put(route('anslet.sections.update', $faq), [
        'name' => 'Forum', 'slug' => 'forum', 'type' => 'forum', 'layout' => 'website',
    ])->assertSessionMissing('errors');
    expect($faq->refresh()->layout)->toBeNull();
    $this->get('/anslet/forum')->assertOk()->assertDontSeeText('Acme website');
});

it('uses the host component for browsing, searching and reading published pages only', /** @throws Throwable */ function (SectionType $type) {
    Section::add('Guides', $type, visibility: SectionVisibility::Public, prefix: '', layout: 'website');
    $page = ['title' => 'Plans & pricing', 'folder' => 'account', 'markdown' => 'Choose **annual** billing.', 'published' => 1];
    $this->actingAsAdmin()->post('/guides/articles', $page)->assertSessionMissing('errors');
    $this->post('/guides/articles', ['title' => 'Internal draft', 'published' => 0] + $page)->assertSessionMissing('errors');
    $this->get('/guides')->assertSeeText('Manage articles')->assertSeeText('Acme website');
    $this->get('/guides/articles')->assertOk()->assertSeeText('Internal draft')->assertDontSeeText('Acme website');
    $this->actingAsGuest();
    $read = '/guides/read/account/plans-pricing';
    foreach (['/guides', '/guides/browse/account', '/guides?query=annual', $read] as $path) {
        $heading = $type === SectionType::KnowledgeBase && $path === '/guides' ? 'Account' : 'Plans &amp; pricing';
        $response = $this->get($path)->assertOk()
            ->assertSeeInOrder(['<header>Acme website', '<main>', 'class="anslet"', $heading, '</main>', '<footer>Acme footer'], false)
            ->assertDontSeeText('Internal draft')->assertDontSeeText('Manage articles')
            ->assertDontSee('class="section-menu"', false)->assertDontSee('flux.appearance')
            ->assertDontSee('window.AnsletForms')->assertDontSee(':root {', false);
        expect(substr_count($response->getContent(), '<main'))->toBe(1);
        if ($type === SectionType::Documentation) {
            $response->assertSee('class="docs-menu"', false)->assertSee('action="'.url('/guides').'"', false);
        } else {
            $response->assertDontSee('class="docs-menu"', false);
        }
    }
    $this->get($read)->assertSee('<title>Plans &amp; pricing | Acme</title>', false)->assertSee('<strong>annual</strong>', false);
    $this->get('/guides/read/account/internal-draft')->assertNotFound();
    Gate::define('anslet.read-section', fn ($user = null) => false);
    $this->get($read)->assertRedirect('/sign-in');
    $this->get('/guides?query=annual')->assertRedirect('/sign-in');
})->with([SectionType::Documentation, SectionType::KnowledgeBase]);

it('keeps FAQ drafts, notices and management in the standalone dashboard', /** @throws Throwable */ function () {
    $faq = Section::add('Billing', SectionType::Faq, visibility: SectionVisibility::Public);
    $this->actingAsAdmin()->put(route('anslet.sections.update', $faq), [
        'name' => 'Billing', 'slug' => 'billing', 'layout' => 'website',
    ])->assertSessionMissing('errors');
    $manage = route('anslet.faqs.index', $faq);
    $this->post($manage, ['question' => 'Secret plan?', 'answer' => 'Unreleased.'])->assertRedirect($manage);
    $this->get($manage)->assertOk()->assertSeeText('Draft saved.')->assertSeeText('Secret plan?')
        ->assertDontSeeText('Acme website');
    $this->get($manage.'/create')->assertOk()->assertDontSeeText('Acme website');
    $this->post($manage, ['question' => 'Where to pay?', 'answer' => 'Open **Billing**.'])->assertRedirect($manage);
    /** @var Faq $answer */
    $answer = $faq->faqs()->where('question', 'Where to pay?')->sole();
    $this->patch($manage.'/'.$answer->id.'/publication', ['published' => 1])->assertRedirect($manage);
    $this->get('/anslet/billing')->assertOk()->assertSeeText('Acme website')->assertSeeText('Manage FAQs')
        ->assertSee($manage)->assertDontSeeText('Secret plan?');
    $response = $this->actingAsGuest()->get('/anslet/billing?faq='.$answer->id)->assertOk()
        ->assertSee('<title>Billing | Acme</title>', false)
        ->assertSeeText('Where to pay?')->assertDontSeeText('Secret plan?')->assertDontSeeText('Manage FAQs');
    expect($response->getContent())->toMatch('/<details id="faq-'.$answer->id.'"\s+open/');
    $this->get($manage)->assertRedirect('/sign-in');
    $faq->update(['visibility' => SectionVisibility::Registered]);
    $this->get('/anslet/billing')->assertRedirect('/sign-in');
});
