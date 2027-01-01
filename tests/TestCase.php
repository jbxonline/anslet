<?php

namespace Anslet\Tests;

use Anslet\AnsletServiceProvider;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Scout\ScoutServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Permission\PermissionServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [AnsletServiceProvider::class, ScoutServiceProvider::class, PermissionServiceProvider::class, McpServiceProvider::class];
    }

    protected function defineRoutes($router): void
    {
        $router->get('/sign-in', fn () => 'Sign in')->name('login');
    }

    public function actingAsAdmin(): static
    {
        config(['anslet.admins.emails' => ['admin@example.test']]);

        return $this->actingAs(new GenericUser(['id' => 1, 'email' => 'admin@example.test']));
    }
}
