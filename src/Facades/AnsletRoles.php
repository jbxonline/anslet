<?php

namespace Anslet\Facades;

use Anslet\Roles\RoleManager;
use Illuminate\Support\Facades\Facade;

/**
 * @mixin RoleManager
 */
class AnsletRoles extends Facade
{
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        return RoleManager::class;
    }
}
