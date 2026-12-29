<?php

use Anslet\Enums\SectionType;
use Anslet\Enums\SectionVisibility;
use Anslet\Models\Section;
use Illuminate\Support\Facades\Route;

it('moves a section and its nested routes without moving other sections or the dashboard', /** @throws Throwable */ function (bool $cached) {
    if ($cached) {
        Route::setCompiledRoutes(Route::getRoutes()->compile());
    }
    $this->actingAsAdmin();
    $form = ['name' => 'Docs', 'type' => 'documentation', 'visibility' => 'public'];
    $this->post(route('anslet.sections.store'), $form + ['prefix' => 'products/first/'])->assertSessionMissing('errors');
    $section = Section::query()->sole();
    $other = Section::add('FAQ', SectionType::Faq, visibility: SectionVisibility::Public);
    $edit = route('anslet.sections.edit', $section);
    $update = route('anslet.sections.update', $section);
    $base = '/products/first/docs';
    expect($section->prefix)->toBe('/products/first')
        ->and(route('anslet.sections.show', $section, false))->toBe($base)
        ->and(route('anslet.articles.store', ['section' => $section], false))->toBe($base.'/articles')
        ->and(route('anslet.sections.show', $other, false))->toBe('/anslet/faq');
    $this->get('/anslet')->assertRedirect($base);
    $this->get('/anslet/docs')->assertNotFound();
    $this->get($base)->assertOk()->assertSee('href="'.url($base.'/articles/create').'"', false);
    $this->post($base.'/articles', [
        'title' => 'Introduction', 'folder' => 'quick/start', 'markdown' => 'First steps', 'published' => 1,
    ])->assertRedirect($base.'/read/quick/start/introduction');
    $this->get($base.'/read/quick/start/introduction')->assertOk()->assertSeeText('First steps');
    expect(Route::currentRouteName())->toBe('anslet.knowledge-base.read');
    $this->get($edit)->assertOk()->assertSee('id="slug-prefix">/products/first/</span>', false);
    $this->put($update, $form + ['slug' => 'docs', 'prefix' => ''])->assertSessionMissing('errors');
    expect($section->refresh()->prefix)->toBe('')->and(route('anslet.sections.show', $section, false))->toBe('/docs');
    $this->get($base)->assertNotFound();
    $this->get($base.'/articles')->assertNotFound();
    $this->get('/docs/articles')->assertOk()->assertSee('/docs/read/quick/start/introduction');
    $this->actingAsGuest()->get('/docs/read/quick/start/introduction')->assertOk()->assertSeeText('First steps');
    $this->postJson('/docs/articles')->assertUnauthorized();
    $this->get('/anslet/faq')->assertOk();
    $this->actingAsAdmin()->put($update, $form + ['slug' => 'docs'])->assertSessionMissing('errors');
    expect($section->refresh()->prefix)->toBe('');
    $this->put($update, $form + ['slug' => 'docs', 'prefix' => '/anslet'])->assertSessionMissing('errors');
    expect($section->refresh()->prefix)->toBeNull();
    $this->get('/docs')->assertNotFound();
    $this->get('/anslet/docs')->assertOk();
})->with([false, true]);

it('respects host route constraints, fallback routes and generated slugs', function (bool $cached) {
    Route::get('/plans/{plan}', fn () => 'Plan')->whereNumber('plan')->name('host.plan');
    Route::get('/pricing', fn () => 'Pricing')->name('host.pricing');
    Route::fallback(fn () => 'Host fallback')->name('host.fallback');
    if ($cached) {
        Route::setCompiledRoutes(Route::getRoutes()->compile());
    }

    $store = route('anslet.sections.store');
    $this->actingAsAdmin()->post($store, ['name' => 'Pricing', 'type' => 'faq', 'prefix' => ''])->assertSessionHasErrors('slug');
    $this->post($store, ['name' => 'Plan', 'type' => 'faq', 'prefix' => '/plans', 'slug' => '42'])->assertSessionHasErrors('slug');
    expect(Section::query()->count())->toBe(0);
    $this->post($store, ['name' => 'Plan details', 'type' => 'faq', 'prefix' => '/plans', 'visibility' => 'public'])->assertSessionMissing('errors');
    $section = Section::query()->sole();
    $this->get('/plans/plan-details')->assertOk()->assertSeeText('Plan details');
    $this->get('/plans/42')->assertContent('Plan');
    $this->get('/pricing')->assertContent('Pricing');
    $this->get('/plans/unknown')->assertContent('Host fallback');
    $this->get('/plans/plan-details/unknown')->assertContent('Host fallback');
    $this->put(route('anslet.sections.update', $section), ['name' => 'Renamed', 'prefix' => '/', 'slug' => 'pricing'])
        ->assertSessionHasErrors('slug');
    expect($section->refresh()->route_path)->toBe('plans/plan-details')->and($section->name)->toBe('Plan details');
})->with([false, true]);

it('rejects reserved and nested paths in both directions', /** @throws Throwable */ function () {
    $this->actingAsAdmin();
    $store = route('anslet.sections.store');
    Section::add('Chat', SectionType::Channel, prefix: '');
    foreach (['/anslet', '/anslet/dashboard', '/anslet/account/profile', '/anslet/dashboard/roles', '/chat/messages', '/chat/updates/1'] as $path) {
        $this->postJson($store, ['type' => 'faq', 'name' => 'Help', 'prefix' => dirname($path), 'slug' => basename($path)])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
    }
    $this->post($store, ['type' => 'faq', 'name' => 'Inbox', 'prefix' => 'team', 'slug' => 'messages'])->assertSessionMissing('errors');
    $this->post($store, ['type' => 'channel', 'name' => 'Team', 'prefix' => ''])->assertSessionHasErrors('slug');
    $this->post($store, ['type' => 'faq', 'name' => 'Dashboard', 'prefix' => 'help'])->assertSessionMissing('errors');
    $this->get('/help/dashboard')->assertOk();
});

it('retains an explicitly cleared prefix when another field fails validation', /** @throws Throwable */ function () {
    $section = Section::add('FAQ', SectionType::Faq, prefix: '/helpsite');
    $edit = route('anslet.sections.edit', $section);
    $this->actingAsAdmin()->from($edit)->put(route('anslet.sections.update', $section), [
        'name' => 'FAQ', 'slug' => 'sign-in', 'prefix' => '', 'navigation' => 'collapsed', 'show_in_navigation' => '0',
    ])->assertSessionHasErrors('slug');
    $this->get($edit)->assertOk()->assertSee('aria-controls="prefix" aria-expanded="true"', false)
        ->assertSee('aria-label="Section prefix" value=""', false)->assertSee('value="collapsed" selected', false)
        ->assertDontSee('name="show_in_navigation" value="1" checked', false);
    expect($section->refresh()->prefix)->toBe('/helpsite');
});

it('rejects unsafe prefixes and preserves the expanded field on errors', function () {
    $this->actingAsAdmin()->from(route('anslet.dashboard'));
    foreach (['https://host.test', '//host', '/help//docs', '/x/../y', '/help?lang=en', '/#hash', '/%2f', ['help'], str_repeat('x', 256)] as $prefix) {
        $this->post(route('anslet.sections.store'), ['name' => 'Docs', 'type' => 'faq', 'prefix' => $prefix])
            ->assertSessionHasErrors('prefix');
        $this->get(route('anslet.dashboard'))->assertOk()->assertSee('id="prefix-error"', false)->assertSeeText('Use default prefix');
    }
    expect(Section::query()->count())->toBe(0);
});
