<?php

namespace Anslet\Http;

use Anslet\Models\Section;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\Routing;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class SectionRoutes extends Route
{
    public static function register(): void
    {
        // Append after the host's routes, outside the route cache. Laravel still tries
        // a fallback last, so unknown paths remain available to the application.
        Event::listen(Routing::class, function () {
            $router = app('router');
            $routes = $router->getRoutes();
            if (! $routes->getByName('anslet.custom-prefix') instanceof self) {
                $route = new self(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], '{ansletPath}', static fn () => abort(404));
                // Only matches() below can claim a URL, even if this collection is recompiled.
                $routes->add($route->name('anslet.custom-prefix')->where('ansletPath', '(?!)')
                    ->setRouter($router)->setContainer(app()));
            }
        });
    }

    public function matches(Request $request, $includingMethod = true): bool
    {
        if (! $includingMethod || $request->is('/')) {
            return false;
        }

        $path = $request->decodedPath();
        // Only the first 511 bytes can contain a custom prefix and slug.
        $segments = explode('/', substr($path, 0, 511));
        try {
            $sections = Section::query()->whereNotNull('prefix')->whereIn('slug', $segments)->get(['prefix', 'slug']);
        } catch (QueryException $exception) {
            // A host fallback must still work before Anslet's migrations have run.
            if (! Schema::hasColumn('anslet_sections', 'prefix')) {
                return false;
            }

            throw $exception;
        }
        /** @var Section $section */
        foreach ($sections as $section) {
            if (! str_starts_with($path.'/', $section->route_path.'/')) {
                continue;
            }

            foreach ($this->router->getRoutes()->get($request->method()) as $template) {
                if (self::isSectionRoute($template) && ($route = self::at($template, $section))->matches($request)) {
                    $request->attributes->set(self::class, $route);

                    return true;
                }
            }
        }

        return false;
    }

    public function bind(Request $request): Route
    {
        // Dispatch the original controller, middleware, parameter constraints and route name.
        return $request->attributes->get(self::class)->bind($request);
    }

    private static function isSectionRoute(Route $route): bool
    {
        return $route->bindingFieldFor('section') === 'route_path' && str_starts_with((string) $route->getName(), 'anslet.');
    }

    private static function at(Route $template, Section $section): Route
    {
        $route = clone $template;
        $route->compiled = null;

        return $route->where('section', preg_quote($section->route_path, '#'));
    }

    public static function validate(Section $section): void
    {
        $path = '/'.$section->route_path;
        $dashboard = '/'.trim(config('anslet.dashboard.path'), '/');
        if ($path === rtrim(Section::urlPrefix(), '/') || str_starts_with($path.'/', $dashboard.'/')) {
            self::unavailable($path);
        }

        $probe = Request::create(request()->getSchemeAndHttpHost().$path);
        $templates = [];
        foreach (app('router')->getRoutes() as $route) {
            if ($route instanceof self || $route->isFallback || $route->named('anslet.sections.show')) {
                continue;
            }

            if ($route->matches($probe, false)) {
                self::unavailable($path);
            }

            if (self::isSectionRoute($route)) {
                $templates[] = $route;
            }
        }

        // Check both directions. Adding /help must not take over an existing /help/messages.
        /** @var Section $other */
        foreach (Section::query()->whereKeyNot($section->getKey())->get(['slug', 'prefix']) as $other) {
            if (str_starts_with($section->route_path, $other->route_path.'/')) {
                $parent = $other;
                $child = $probe;
            } elseif (str_starts_with($other->route_path, $section->route_path.'/')) {
                $parent = $section;
                $child = Request::create('/'.$other->route_path);
            } else {
                continue;
            }

            if (array_any($templates, fn (Route $route) => self::at($route, $parent)->matches($child, false))) {
                self::unavailable($path);
            }
        }
    }

    private static function unavailable(string $path): never
    {
        throw ValidationException::withMessages(['slug' => "The path $path is already in use. Choose a different prefix or slug."]);
    }
}
