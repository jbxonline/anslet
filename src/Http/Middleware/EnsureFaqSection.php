<?php

namespace Anslet\Http\Middleware;

use Anslet\Enums\SectionType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFaqSection
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->route('section')->type === SectionType::Faq, 404);

        return $next($request);
    }
}
