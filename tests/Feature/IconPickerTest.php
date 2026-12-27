<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Http\Controllers\IconAssetController;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\Section;
use Anslet\Support\FontAwesome;
use Anslet\Tests\Fixtures\WithCustomPath;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Str;

pest()->use(WithCustomPath::class);

it('serves searchable local icons and fonts to signed-in editors at the configured path', function () {
    $url = IconAssetController::url('catalog.json');
    expect($url)->toContain('/customer/help/account/assets/icons/catalog.json?v=');
    $this->getJson($url)->assertUnauthorized();
    $this->actingAs(new GenericUser(['id' => 3]));
    $catalog = $this->getJson($url)->assertOk()->assertHeader('Content-Type', 'application/json');
    $icons = collect($catalog->json())->keyBy('name');
    expect($icons)->toHaveCount(count($catalog->json()))
        ->and($icons['house']['aliases'])->toContain('home')
        ->and($icons['headset']['keywords'])->toContain('support')
        ->and($icons['headset']['brand'])->toBeFalse()
        ->and($icons['github']['brand'])->toBeTrue()
        ->and($icons->every(fn ($icon) => filled($icon['glyph']) && FontAwesome::exists($icon['name'])))->toBeTrue();
    foreach (['solid.woff2', 'brands.woff2'] as $asset) {
        $this->get(IconAssetController::url($asset))->assertOk()->assertHeader('Content-Type', 'font/woff2');
    }
    $this->get('/customer/help/account/assets/icons/other.woff2')->assertNotFound();
});

it('stores overrides per section and restores the current type defaults when cleared', /** @throws Throwable */ function () {
    $attributes = ['name' => 'Help', 'slug' => 'help', 'type' => 'faq', 'visibility' => 'public'];
    $this->actingAsAdmin()->get(route('anslet.dashboard'))->assertOk()
        ->assertSee('data-depends-on="type"', false)->assertSee('Search icons or keywords');
    $this->post(route('anslet.sections.store'), $attributes + [
        'icon' => 'handshake-angle', 'icon_color' => '#db004d',
    ])->assertSessionMissing('errors');
    $section = Section::query()->sole();
    Section::add('More help', SectionType::Faq, visibility: SectionVisibility::Public);
    Section::add('Start', SectionType::SupportHome, visibility: SectionVisibility::Public);
    $this->get(route('anslet.sections.edit', $section))->assertOk()
        ->assertSee('name="icon" value="handshake-angle"', false)
        ->assertSee('name="icon_color" value="#db004d"', false);
    $html = $this->actingAsGuest()->get('/customer/help/start')->assertOk()->getContent();
    foreach (['data-icon="handshake-angle"', '--icon-color: #db004d', 'data-icon="circle-question"'] as $part) {
        expect(substr_count($html, $part))->toBe(2);
    }
    expect($html)->not->toContain('icons/catalog.json', 'AnsletSolid', 'icon-picker');

    $url = route('anslet.sections.update', $section);
    $this->actingAsAdmin()->put($url, ['type' => 'forum'] + $attributes)->assertSessionMissing('errors');
    expect($section->refresh()->icon)->toBe('handshake-angle')->and($section->icon_color)->toBe('#db004d');
    $this->put($url, ['type' => 'forum', 'icon' => '', 'icon_color' => ''] + $attributes)->assertSessionMissing('errors');
    expect($section->refresh()->icon)->toBeNull()->and($section->icon_color)->toBeNull();
    $this->get(route('anslet.dashboard'))->assertSee('data-icon="comments"', false)->assertDontSee('handshake-angle');
});

it('keeps channel privacy indicators alongside a custom channel icon', /** @throws Throwable */ function () {
    $channel = Section::add('News', SectionType::Channel, visibility: SectionVisibility::Private);
    $this->actingAsAdmin()->put(route('anslet.sections.update', $channel), [
        'name' => 'News', 'slug' => 'news', 'icon' => 'bullhorn', 'icon_color' => '#0258ae',
    ])->assertSessionMissing('errors');
    $html = $this->get(route('anslet.sections.show', $channel))->assertOk()->getContent();
    $links = Str::betweenFirst($html, 'class="channel-links">', '</details>');
    expect($links)->toContain('data-icon="bullhorn"', '--icon-color: #0258ae', 'aria-label="Private channel"')
        ->and(Str::after($html, 'class="panel channel timeline"'))->toContain('data-icon="bullhorn"');
});

it('rejects unknown icons and malformed colours without changing section or article data', /** @throws Throwable */ function () {
    $section = Section::add('Library', SectionType::KnowledgeBase, icon: 'book');
    $this->actingAsAdmin();
    foreach (['missing-icon-anslet', '../secret', ['book']] as $name) {
        $invalid = ['icon' => $name, 'icon_color' => '#ffffff;background:url(x)'];
        $this->put(route('anslet.sections.update', $section), $invalid + ['name' => 'Change', 'slug' => 'change'])
            ->assertSessionHasErrors(['icon', 'icon_color']);
        $this->post(route('anslet.articles.store', $section), $invalid + ['title' => 'Title', 'markdown' => 'Body', 'published' => 1])
            ->assertSessionHasErrors(['icon', 'icon_color']);
    }
    expect($section->refresh()->name)->toBe('Library')->and($section->icon)->toBe('book');
    $this->assertDatabaseCount('anslet_knowledge_base_articles', 0);
    $this->get(route('anslet.articles.create', $section))->assertOk()->assertSee('id="icon-error"', false)
        ->assertDontSee('background:url(x)', false);
});

it('uses the same picker for articles and folder introductions and retains choices after validation', /** @throws Throwable */ function () {
    $section = Section::add('Manual', SectionType::KnowledgeBase);
    $root = route('anslet.sections.show', $section);
    $this->actingAsAdmin()->get($root.'/articles/create')->assertOk()
        ->assertSee('data-depends-on="overview"', false)->assertDontSee('placeholder="book-open"', false);
    $input = ['title' => 'Basics', 'folder' => 'help', 'markdown' => 'Start here.', 'published' => 1];
    $choice = ['icon' => 'github', 'icon_color' => '#0123ab'];
    $this->post($root.'/articles', $choice)->assertSessionHasErrors('title');
    $this->get($root.'/articles/create')->assertSee('name="icon" value="github"', false)
        ->assertSee('name="icon_color" value="#0123ab"', false);
    $this->post($root.'/articles', $choice + $input)->assertRedirect($root.'/read/help/basics');
    $article = KnowledgeBaseArticle::query()->sole();
    $this->post($root.'/articles', ['overview' => 1, 'icon' => 'course', 'icon_color' => '#b35010'] + $input)
        ->assertRedirect($root.'/browse/help');
    $this->get($root)->assertSee('data-icon="graduation-cap"', false)->assertSee('--icon-color: #b35010', false);
    $this->get($root.'/browse/help')->assertSee('--icon-color: #b35010', false)->assertSee('--icon-color: #0123ab', false);
    foreach (['/read/help/basics', '?query=Basics'] as $path) {
        $this->get($root.$path)->assertSee('data-icon="github"', false)->assertSee('--icon-color: #0123ab', false);
    }

    $url = $root.'/articles/'.$article->id;
    $this->put($url, ['icon' => 'fa-star', 'icon_color' => '#CC5500'] + $input)->assertSessionMissing('errors');
    $this->get($url.'/edit')->assertSee('name="icon" value="fa-star"', false);
    $section->update(['type' => SectionType::Documentation]);
    $this->get($root.'/read/help/basics')->assertSee('data-icon="star"', false)->assertSee('--icon-color: #CC5500', false);
    $this->put($url, ['icon' => '', 'icon_color' => ''] + $input)->assertSessionMissing('errors');
    expect($article->refresh()->icon)->toBeNull()->and($article->icon_color)->toBeNull();
});

it('can render two independent picker fields with one copy of their assets', function () {
    $this->actingAsAdmin();
    $this->withViewErrors(['first_color' => 'Choose a colour.']);
    $html = (string) $this->blade(<<<'BLADE'
        @extends('anslet::layout')
        @section('content')
            <form>
                <x-anslet::icon-picker name="first" color-name="first_color" value="star" color="#ab32cd" />
                <x-anslet::icon-picker name="second" color-name="second_color" value="book" />
            </form>
        @endsection
        BLADE);
    expect($html)->toContain('name="first" value="star"', 'name="first_color" value="#ab32cd"',
        'name="second" value="book"', 'name="second_color" value=""', 'id="first"', 'id="second"', 'id="first-error"')
        ->not->toContain('id="second-error"')
        ->and(substr_count($html, '@font-face { font-family: AnsletSolid'))->toBe(1)
        ->and(substr_count($html, 'async function loadIcons()'))->toBe(1);
});
