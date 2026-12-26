<?php

use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    $this->actingAsAdmin();
});

it('moves the dashboard and form together when the host changes the path', function () {
    $this->get('/anslet/dashboard')->assertNotFound();
    $this->post('/anslet/dashboard/sections')->assertNotFound();
    $this->get('/ops/support')->assertOk()->assertSee('action="'.url('/ops/support/sections').'"', false);
    $this->post('/ops/support/sections', ['name' => 'Welcome', 'type' => 'faq'])
        ->assertRedirect('/ops/support');
});

it('saves a section and lists it after reload', function (string $type, string $label) {
    $this->post(route('anslet.sections.store'), [
        'name' => 'Getting started',
        'type' => $type,
        'slug' => 'override',
        'position' => 99,
        'is_active' => false,
    ])->assertRedirect(route('anslet.dashboard'));

    $this->assertDatabaseHas('anslet_sections', [
        'name' => 'Getting started',
        'type' => $type,
        'slug' => 'getting-started',
        'position' => 0,
        'is_active' => true,
    ]);

    $this->get(route('anslet.dashboard'))->assertSee('Added');
    $this->get(route('anslet.dashboard'))
        ->assertOk()
        ->assertDontSee('No sections yet')
        ->assertSeeInOrder(['Getting started', $label, 'Add section']);
})->with([
    ['faq', 'FAQ'],
    ['knowledge_base', 'Knowledge base'],
    ['forum', 'Forum'],
    ['chat', 'Chat'],
    ['system_feed', 'System feed'],
]);

it('keeps sections of the same type with colliding slugs distinct', function () {
    foreach (['Billing', 'Billing!', '💡'] as $name) {
        $this->post(route('anslet.sections.store'), ['name' => $name, 'type' => 'faq'])
            ->assertRedirect(route('anslet.dashboard'));
    }

    expect(Section::query()->pluck('slug')->filter()->unique())->toHaveCount(3);
    $this->get(route('anslet.dashboard'))->assertSeeInOrder(['Billing', 'Billing!', '💡']);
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
    'array input' => [['name' => ['Help'], 'type' => ['faq']], ['name', 'type']],
]);
