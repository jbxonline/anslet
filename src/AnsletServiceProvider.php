<?php

namespace Anslet;

use Illuminate\Support\ServiceProvider;

class AnsletServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->replaceConfigRecursivelyFrom(__DIR__.'/../config/anslet.php', 'anslet');
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'anslet');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/anslet.php' => config_path('anslet.php'),
            ], 'anslet-config');
        }
    }
}
