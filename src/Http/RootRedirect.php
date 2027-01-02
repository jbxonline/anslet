<?php

namespace Anslet\Http;

use Anslet\Http\Controllers\SectionController;
use Anslet\Http\Middleware\DesktopSession;
use Anslet\Models\Section;
use Anslet\Models\Settings;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\Routing;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollectionInterface;
use Illuminate\Support\Facades\Event;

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
            ->middleware(['web', DesktopSession::class])->name(self::NAME);

        // Laravel replaces the generator's routes when it loads the route cache.
        // Resolve the generator first so our callback runs after Laravel's own rebind.
        $registerUrl = static function (Application $app, RouteCollectionInterface $routes) use ($route): void {
            $app['url']->setRoutes(new UrlRoutes($routes, $route));
        };
        $registerUrl(app(), app('router')->getRoutes());
        app()->rebinding('routes', $registerUrl);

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
