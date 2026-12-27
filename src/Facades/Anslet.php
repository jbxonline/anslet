<?php

namespace Anslet\Facades;

use Anslet\SystemFeed;
use Illuminate\Support\Facades\Facade;

/**
 * @mixin SystemFeed
 */
class Anslet extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return SystemFeed::class;
    }
}
