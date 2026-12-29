<?php

namespace Anslet\Support;

use Illuminate\Support\Facades\Blade;
use Illuminate\View\Compilers\ComponentTagCompiler;
use InvalidArgumentException;

class HostLayouts
{
    /** @return array<string, string> Layout names keyed by their saved identifiers. */
    public static function options(): array
    {
        $layouts = [];
        foreach ((array) config('anslet.layouts') as $key => $layout) {
            if (is_string($key) && self::component($key) !== null) {
                $layouts[$key] = $layout['name'];
            }
        }

        return $layouts;
    }

    public static function component(?string $key): ?string
    {
        if ($key === null || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $key)) {
            return null;
        }

        $layout = config('anslet.layouts')[$key] ?? null;
        $component = $layout['component'] ?? null;
        if (! is_string($layout['name'] ?? null) || blank($layout['name'])
            || ! is_string($component) || ! preg_match('/^[\w\-:.]+$/D', $component)) {
            return null;
        }

        // A host may have removed a component between deployments. Only handle
        // lookup failures here. Errors inside a registered layout should surface.
        $compiler = new ComponentTagCompiler(
            Blade::getClassComponentAliases(), Blade::getClassComponentNamespaces(), app('blade.compiler')
        );
        try {
            $compiler->componentClass($component);
        } catch (InvalidArgumentException) {
            return null;
        }

        return $component;
    }
}
