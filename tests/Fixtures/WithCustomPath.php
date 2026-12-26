<?php

namespace Anslet\Tests\Fixtures;

trait WithCustomPath
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('anslet.dashboard.path', '/ops/support/');
    }
}
