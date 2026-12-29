<?php

use Anslet\Http\Controllers\SectionController;
use Anslet\Http\RootRedirect;
use Anslet\Tests\Fixtures\WithHostRouteResolver;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

pest()->use(WithHostRouteResolver::class);

it('preserves a host resolver installed before Anslet boots', function (bool $cached) {
    if ($cached) {
        Route::setCompiledRoutes(Route::getRoutes()->compile());
    }

    $alias = 'host.early';
    expect(route($alias))->toBe('/early')
        ->and(route(RootRedirect::NAME))->toBe(url('/anslet'))
        ->and(fn () => route($alias.'.unknown'))->toThrow(RouteNotFoundException::class);
})->with([false, true]);

it('generates the support URL when the host installs a resolver after boot', function (bool $cached) {
    URL::resolveMissingNamedRoutesUsing(static fn ($name) => '/host/'.$name);
    if ($cached) {
        Route::setCompiledRoutes(Route::getRoutes()->compile());
    }

    $alias = 'host.late';
    expect(route(RootRedirect::NAME, ['lang' => 'fr'], false))->toBe('/anslet?lang=fr')
        ->and(route(RootRedirect::NAME))->toBe(url('/anslet'))
        ->and(route($alias))->toBe('/host/'.$alias)
        ->and(route('anslet.dashboard'))->toBe(url('/anslet/dashboard'))
        ->and(action([SectionController::class, 'index']))->toBe(url('/anslet/dashboard'))
        ->and(Route::has(RootRedirect::NAME))->toBeFalse();

    $this->get('/anslet')->assertRedirect('/sign-in');
    expect(route($alias))->toBe('/host/'.$alias);
})->with([false, true]);

it('prefers a registered host route over the support URL fallback', function (bool $cached) {
    Route::get('/help', fn () => 'Host help')->name(RootRedirect::NAME);
    Route::getRoutes()->refreshNameLookups();
    if ($cached) {
        Route::setCompiledRoutes(Route::getRoutes()->compile());
    }

    expect(route(RootRedirect::NAME))->toBe(url('/help'));
    $this->get('/help')->assertContent('Host help');
})->with([false, true]);
