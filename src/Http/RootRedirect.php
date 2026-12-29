<?php

namespace Anslet\Http;

use Anslet\Http\Controllers\SectionController;
use Anslet\Models\Section;
use Anslet\Models\Settings;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\Routing;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;

final class RootRedirect extends Route
{
    public const string NAME = 'anslet.home';

    public static function path(): ?string
    {
        $root = rtrim(Section::urlPrefix(), '/') ?: '/';
        $dashboard = '/'.trim(config('anslet.dashboard.path'), '/');

        return $root === $dashboard ? null : $root;
    }

    public static function register(): void
    {
        $root = self::path();
        if ($root === null) {
            return;
        }

        $path = ltrim($root, '/') ?: '/';
        $route = (new self('GET', $path, [SectionController::class, 'home']))
            ->middleware('web')->name(self::NAME);

        // Keep URL generation independent of the request-time redirect and route cache.
        URL::resolveMissingNamedRoutesUsing(fn ($name, $parameters, $absolute) => $name === self::NAME
            ? URL::toRoute($route, $parameters, $absolute) : null);

        // Register outside the compiled routes so toggling the redirect needs no cache rebuild.
        Event::listen(Routing::class, function (Routing $event) use ($route, $path) {
            $request = $event->request;
            if ($request->decodedPath() !== $path || ! in_array($request->method(), $route->methods(), true)) {
                return;
            }

            $router = app('router');
            $routes = $router->getRoutes();
            $registered = $routes->hasNamedRoute(self::NAME);
            if (! $registered && isset($routes->get('GET')[$path])) {
                return; // The host already serves this URL.
            }

            $settings = Settings::current();
            if (! $settings->root_redirect_enabled) {
                return;
            }

            $request->attributes->set(self::class, $settings->root_redirect_section_id);
            if (! $registered) {
                $routes->add($route->setRouter($router)->setContainer(app()));
            }
        });
    }

    // Long-lived workers can retain a route added by an earlier request.
    public function matches(Request $request, $includingMethod = true): bool
    {
        return $request->attributes->has(self::class) && parent::matches($request, $includingMethod);
    }
}
