<?php

use Anslet\Enums\SectionType;
use Anslet\Models\Section;
use Anslet\Tests\Fixtures\WithCustomPath;

pest()->use(WithCustomPath::class);

beforeEach(function () {
    $this->actingAsAdmin();
});

it('saves the dashboard order and uses it for the menu and entry point without Home', /** @throws Throwable */ function () {
    $billing = Section::add('Billing', SectionType::Faq);
    $this->get('/ops/support')->assertOk()->assertDontSee('aria-label="Move Billing"', false);
    $guides = Section::add('Guides', SectionType::KnowledgeBase);
    $this->get('/ops/support')->assertSee('aria-label="Move Billing"', false)
        ->assertSee('aria-label="Move Guides"', false);

    $this->putJson('/ops/support/sections/order', ['order' => [(string) $guides->id, (string) $billing->id]])
        ->assertNoContent();

    expect(Section::inDisplayOrder()->pluck('position', 'slug')->all())->toBe(['guides' => 0, 'billing' => 1]);
    $this->get('/ops/support')->assertSeeInOrder(['aria-label="Sections"', 'Guides', 'Billing', '</nav>',
        'Configure Guides', 'Configure Billing'], false);
    $this->get('/customer/help')->assertRedirect('/customer/help/guides');
});

it('pins Home and reorders all other sections including hidden ones, ties and gaps', /** @throws Throwable */ function (bool $hidden) {
    $billing = Section::add('Billing', SectionType::Faq);
    $home = Section::add('Start', SectionType::SupportHome);
    $home->update(['visibility' => $hidden ? 'hidden' : 'registered']);
    $this->get('/ops/support')->assertDontSee('aria-label="Move Billing"', false);
    $archive = Section::add('Archive', SectionType::Channel);
    $archive->update(['position' => 1, 'visibility' => 'hidden']);
    $news = Section::add('News', SectionType::Channel);
    $news->update(['position' => 9]);

    $this->get('/ops/support')->assertOk()->assertDontSee('aria-label="Move Start"', false)
        ->assertSee('aria-label="Move Archive"', false);
    $this->putJson(route('anslet.sections.reorder'), [
        'order' => [$home->id, $news->id, $archive->id, $billing->id],
    ])->assertNoContent();

    expect(Section::inDisplayOrder()->pluck('position', 'slug')->all())
        ->toBe(['start' => 0, 'news' => 1, 'archive' => 2, 'billing' => 3])
        ->and($archive->refresh()->visibility->value)->toBe('hidden');
    $this->get('/ops/support')->assertSeeInOrder(['Configure Start', 'Configure News', 'Configure Archive', 'Configure Billing']);
    $this->get('/customer/help')->assertRedirect($hidden ? '/customer/help/news' : '/customer/help/start');
})->with([true, false]);

it('rejects moving Home and invalid or outdated lists without changing any position', /** @throws Throwable */ function () {
    $home = Section::add('Start', SectionType::SupportHome);
    $home->update(['visibility' => 'hidden']);
    $one = Section::add('One', SectionType::Channel);
    $two = Section::add('Two', SectionType::Faq);
    $two->update(['position' => 7]);

    foreach ([
        [$two->id, $home->id, $one->id],
        [$home->id, $one->id],
        [$home->id, $two->id, $two->id],
        [$home->id, $two->id, 999],
        [$home->id, $two->id, 'invalid'],
        ['first' => $home->id, 'second' => $two->id, 'third' => $one->id],
    ] as $order) {
        $this->putJson(route('anslet.sections.reorder'), compact('order'))->assertUnprocessable();
        expect(Section::inDisplayOrder()->pluck('position', 'slug')->all())->toBe(['start' => 0, 'one' => 1, 'two' => 7]);
    }
});

it('rechecks administrator access before saving an order', /** @throws Throwable */ function () {
    $one = Section::add('One', SectionType::Channel);
    $two = Section::add('Two', SectionType::Faq);
    $this->get('/ops/support')->assertOk();
    $input = ['order' => [$two->id, $one->id]];
    config(['anslet.admins.emails' => []]);

    $this->putJson(route('anslet.sections.reorder'), $input)->assertForbidden();
    $this->actingAsGuest()->putJson(route('anslet.sections.reorder'), $input)->assertUnauthorized();
    expect(Section::inDisplayOrder()->modelKeys())->toBe([$one->id, $two->id]);
});
