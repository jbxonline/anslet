<?php

use Anslet\Enums\SectionType;
use Anslet\Models\Faq;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Support\Str;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    $this->actingAsAdmin();
});

it('keeps the configured menu on the dashboard and highlights the section on nested pages', /** @throws Throwable */ function () {
    $faq = Section::add('Sales & billing', SectionType::Faq);
    Section::add('Community', SectionType::Chat);
    expect(route('anslet.home'))->toBe(url('/customer/help'));
    $this->get('/anslet')->assertNotFound();
    $this->get('/customer/help')->assertRedirect('/customer/help/sales-billing');

    foreach ([route('anslet.dashboard'), route('anslet.sections.edit', $faq), route('anslet.faqs.create', $faq)] as $url) {
        $page = $this->get($url)->assertOk()->assertSee('aria-label="Sections"', false);
        $menu = Str::betweenFirst($page->getContent(), 'aria-label="Sections">', '</nav>');
        expect($menu)->toContain('href="'.url('/customer/help/sales-billing').'"', 'Sales &amp; billing', 'href="'.url('/customer/help/community').'"')
            ->and(substr_count($menu, 'aria-current="location"'))->toBe($url === route('anslet.dashboard') ? 0 : 1);
    }
});

it('moves the dashboard and form together when the host changes the path', function () {
    $this->get('/anslet/dashboard')->assertNotFound();
    $this->post('/anslet/dashboard/sections')->assertNotFound();
    $this->get('/ops/support')->assertOk()->assertSee('action="'.url('/ops/support/sections').'"', false);
    $this->post('/ops/support/sections', ['name' => 'Welcome', 'type' => 'faq'])
        ->assertRedirect('/ops/support');
});

it('links the section picker to a separate form for the new section', function () {
    $html = $this->get(route('anslet.dashboard'))->assertOk()->getContent();
    $picker = Str::betweenFirst($html, 'id="add-section">', '</fieldset>');
    $form = Str::betweenFirst($html, 'id="section-details"', '</form>');

    expect(substr_count($picker, 'form="section-details"'))->toBe(count(SectionType::cases()))
        ->and($picker)->not->toContain('name="name"', 'name="slug"', 'name="visibility"', '<button')
        ->and($form)->toContain(
            'action="'.route('anslet.sections.store').'"', 'name="name"', 'name="slug"', 'name="visibility"',
            'href="'.route('anslet.dashboard').'">Cancel</a>', 'type="submit">Save</button>',
        );
});

it('generates a section path independently of the dashboard path', function () {
    $this->get(route('anslet.dashboard'))->assertOk()
        ->assertSee('name="slug"', false)
        ->assertSee('placeholder="getting-started"', false);

    $this->post(route('anslet.sections.store'), ['name' => 'Café & Billing!', 'type' => 'faq'])
        ->assertRedirect(route('anslet.dashboard'));

    expect(Section::query()->sole()->slug)->toBe('cafe-billing');
    $this->get(route('anslet.dashboard'))->assertSee('/customer/help/cafe-billing');
});

it('keeps the configured prefix out of the stored slug', function () {
    $this->get(route('anslet.dashboard'))->assertSee('id="slug-prefix">/customer/help/</span>', false);

    $this->post(route('anslet.sections.store'), ['name' => 'New releases', 'type' => 'system_feed', 'slug' => '   '])
        ->assertRedirect('/ops/support');

    expect(Section::query()->sole()->slug)->toBe('new-releases');
});

it('saves a custom section slug and lists it after reload', function (string $type, string $label) {
    $this->post(route('anslet.sections.store'), [
        'name' => 'Getting started',
        'type' => $type,
        'slug' => 'quick-start',
        'position' => 99,
    ])->assertRedirect(route('anslet.dashboard'));

    $this->assertDatabaseHas('anslet_sections', [
        'name' => 'Getting started',
        'type' => $type,
        'slug' => 'quick-start',
        'position' => 0,
        'visibility' => 'hidden',
    ]);

    $this->get(route('anslet.dashboard'))->assertSee('Added');
    $this->get(route('anslet.dashboard'))
        ->assertOk()
        ->assertDontSee('No sections yet')
        ->assertSeeInOrder(['Getting started', '/customer/help/quick-start', $label, 'Configure Getting started', 'Add section'])
        ->assertSee(route('anslet.sections.edit', Section::query()->sole()));
})->with([
    ['faq', 'FAQ'],
    ['knowledge_base', 'Knowledge base'],
    ['documentation', 'Documentation'],
    ['forum', 'Forum'],
    ['chat', 'Chat'],
    ['system_feed', 'System feed'],
]);

it('configures only the chosen section and updates its dashboard order and status', /** @throws Throwable */ function () {
    $section = Section::add('Questions', SectionType::Faq);
    $other = Section::add('News', SectionType::SystemFeed);
    $url = '/ops/support/sections/'.$section->id;

    $this->get($url.'/edit')->assertOk()
        ->assertSee('Section settings')
        ->assertSee('action="'.url($url).'"', false)
        ->assertSee('value="Questions"', false)
        ->assertSee('value="questions"', false)
        ->assertSee('value="faq" selected', false)
        ->assertSee('name="visibility"', false)->assertDontSee('name="is_active"', false);

    $this->put($url, [
        'id' => $other->id,
        'name' => 'Community',
        'slug' => 'forum',
        'type' => 'forum',
        'position' => '10',
        'visibility' => 'hidden',
    ])->assertRedirect('/ops/support');

    $this->assertDatabaseHas('anslet_sections', [
        'id' => $section->id, 'name' => 'Community', 'slug' => 'forum',
        'type' => 'forum', 'position' => 10, 'visibility' => 'hidden',
    ]);
    $this->get('/ops/support')->assertSee('Updated')
        ->assertSeeInOrder(['News', '/customer/help/news', 'Community', 'Hidden', '/customer/help/forum'])
        ->assertSee(url($url.'/edit'));
    $this->get($url.'/edit')->assertOk()->assertSee('value="10"', false)
        ->assertSee('value="hidden" selected', false);
});

it('allows a section to keep its slug when renamed', /** @throws Throwable */ function (string $slug) {
    $section = Section::add('Billing', SectionType::Faq, $slug);
    $this->patch(route('anslet.sections.update', $section), ['name' => 'Payment help', 'slug' => $slug])
        ->assertRedirect('/ops/support');

    expect($section->refresh()->name)->toBe('Payment help')
        ->and($section->slug)->toBe($slug)
        ->and($section->type)->toBe(SectionType::Faq)
        ->and($section->visibility)->toBeNull();
})->with(['billing', 'customer-billing']);

it('shows validation errors on the settings page and preserves saved data', /** @throws Throwable */ function () {
    $section = Section::add('General', SectionType::Chat);
    $other = Section::add('Orders', SectionType::Faq);
    $edit = route('anslet.sections.edit', $section);
    $update = route('anslet.sections.update', $section);

    $this->from($edit)->put($update, [
        'name' => 'Renamed', 'slug' => $other->slug, 'type' => 'unknown',
        'position' => -1, 'visibility' => 'invalid',
    ])->assertRedirect($edit)->assertSessionHasErrors(['slug', 'type', 'position', 'visibility']);
    $this->get($edit)->assertOk()->assertSee('value="Renamed"', false)
        ->assertSee('value="orders"', false)->assertSee('id="slug-error"', false)
        ->assertSeeInOrder([
            'id="type" name="type"', 'aria-describedby="type-error"', '</select>', 'id="type-error"',
            'id="position"', 'aria-describedby="position-help position-error"', 'id="position-error"', 'id="position-help"',
            'id="visibility"', 'aria-describedby="visibility-help visibility-error"', 'aria-invalid="true"',
            '</select>', 'role="alert" data-field-error id="visibility-error"', 'id="visibility-help"',
        ], false);
    $this->put($update, ['name' => '', 'slug' => ''])->assertSessionHasErrors(['name', 'slug']);
    $this->put($update, ['name' => 'Renamed', 'slug' => '/bad?query'])->assertSessionHasErrors('slug');

    expect($section->refresh()->name)->toBe('General')->and($section->slug)->toBe('general');
});

it('keeps FAQ content attached and prevents changing its section type', /** @throws Throwable */ function () {
    $section = Section::add('Help', SectionType::Faq);
    /** @var Faq $faq */
    $faq = $section->faqs()->save(new Faq(['question' => 'Why?', 'answer' => 'Because.']));
    $url = route('anslet.sections.update', $section);
    $details = ['name' => 'Orders', 'slug' => 'orders'];

    $this->get(route('anslet.sections.edit', $section))->assertOk()->assertSee('name="type" disabled', false);
    $this->put($url, $details + ['type' => 'chat'])->assertSessionHasErrors('type');
    $this->put($url, $details)->assertRedirect('/ops/support');

    expect($section->refresh()->type)->toBe(SectionType::Faq);
    $this->get(route('anslet.faqs.index', $section))->assertOk()->assertSee('Orders')->assertSee($faq->question);
});

it('rechecks administrator access on both settings routes', /** @throws Throwable */ function () {
    $section = Section::add('Billing', SectionType::Faq);
    config(['anslet.admins.emails' => []]);

    $this->get(route('anslet.sections.edit', $section))->assertForbidden();
    $this->put(route('anslet.sections.update', $section), ['name' => 'Other', 'slug' => 'other'])->assertForbidden();
    expect($section->refresh()->name)->toBe('Billing');
});

it('keeps sections of the same type with colliding slugs distinct', function () {
    foreach (['Billing', 'Billing!', '💡'] as $name) {
        $this->post(route('anslet.sections.store'), ['name' => $name, 'type' => 'faq'])
            ->assertRedirect(route('anslet.dashboard'));
    }

    $slugs = Section::query()->orderBy('id')->pluck('slug');
    expect($slugs[0])->toBe('billing')
        ->and($slugs[1])->toStartWith('billing-')
        ->and($slugs[2])->toBe('section');
    $this->get(route('anslet.dashboard'))->assertSeeInOrder(['Billing', 'Billing!', '💡']);
});

it('rejects a duplicate custom slug and keeps the submitted form values', function () {
    $this->post(route('anslet.sections.store'), ['name' => 'Billing', 'type' => 'faq']);
    $this->from(route('anslet.dashboard'))->post(route('anslet.sections.store'), [
        'name' => 'Invoices',
        'type' => 'chat',
        'slug' => 'billing',
    ])->assertRedirect(route('anslet.dashboard'))->assertSessionHasErrors('slug');

    $this->get(route('anslet.dashboard'))->assertOk()
        ->assertSee('value="chat" checked', false)
        ->assertSee('value="Invoices"', false)
        ->assertSee('value="billing"', false)
        ->assertSee('id="slug-error"', false);
    expect(Section::query()->sole()->name)->toBe('Billing');
});

it('escapes administrator-supplied section names', function () {
    $name = '<b>Billing</b>';
    $this->post(route('anslet.sections.store'), ['name' => $name, 'type' => 'faq']);
    $this->get(route('anslet.dashboard'))->assertSee($name)->assertDontSee($name, false);
});

it('rejects invalid section data', function (array $input, array $errors) {
    $this->from(route('anslet.dashboard'))
        ->post(route('anslet.sections.store'), $input)
        ->assertRedirect(route('anslet.dashboard'))
        ->assertSessionHasErrors($errors);

    $this->get(route('anslet.dashboard'))->assertOk()->assertSee('class="error"', false);
    $this->assertDatabaseCount('anslet_sections', 0);
})->with([
    'missing fields' => [[], ['name', 'type']],
    'blank name' => [['name' => '   ', 'type' => 'chat'], ['name']],
    'long name' => [['name' => str_repeat('x', 101), 'type' => 'forum'], ['name']],
    'unknown type' => [['name' => 'Inbox', 'type' => 'ticket'], ['type']],
    'array input' => [['name' => ['Help'], 'type' => ['faq'], 'slug' => ['help']], ['name', 'type', 'slug']],
    'external URL' => [['name' => 'Help', 'type' => 'faq', 'slug' => 'https://example.com'], ['slug']],
    'empty path segment' => [['name' => 'Help', 'type' => 'faq', 'slug' => '//example'], ['slug']],
    'parent directory' => [['name' => 'Help', 'type' => 'knowledge_base', 'slug' => '/guides/../docs'], ['slug']],
    'long slug' => [['name' => 'Help', 'type' => 'faq', 'slug' => str_repeat('a', 256)], ['slug']],
]);
