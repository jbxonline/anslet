<?php

namespace Anslet\Http\Middleware;

use Anslet\Enums\SectionType;
use Anslet\Support\Profile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureForum
{
    public function handle(Request $request, Closure $next): Response
    {
        $section = $request->route('section');
        abort_unless($section->is_active && $section->type === SectionType::Forum, 404);

        if (! Profile::forUser($request->user())->canInteract()) {
            abort_unless($request->routeIs('anslet.topics.create', 'anslet.topics.show'), 403);

            return to_route('anslet.sections.show', $section);
        }

        return $next($request);
    }
}
