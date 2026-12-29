<?php

namespace Anslet\Tests\Fixtures;

trait WithHostRouteResolver
{
    protected function defineEnvironment($app): void
    {
        // Testbench runs this before the package service provider boots.
        $app['url']->resolveMissingNamedRoutesUsing(static fn ($name) => $name === 'host.early' ? '/early' : null);
    }
}
