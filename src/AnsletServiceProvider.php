<?php

namespace Anslet;

use Anslet\Console\CloseInactiveTickets;
use Anslet\Console\Doctor;
use Anslet\Console\IndexKnowledgeBase;
use Anslet\Http\Middleware\DesktopSession;
use Anslet\Http\RootRedirect;
use Anslet\Http\SectionRoutes;
use Anslet\Models\DesktopDevice;
use Anslet\Models\KnowledgeBaseArticle;
use Anslet\Models\McpClient;
use Anslet\Models\McpConnection;
use Anslet\Roles\CustomRoleDriver;
use Anslet\Roles\RoleDriver;
use Anslet\Roles\SpatieRoleDriver;
use Anslet\Support\KnowledgeBaseStorage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use LogicException;

class AnsletServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Some sites configured their own field mappings while 'host' was the default.
        $config = $this->app['config'];
        if (! $config->has('anslet.profile.driver') && $config->get('anslet.profile.host')) {
            $config->set('anslet.profile.driver', 'host');
        }

        $this->replaceConfigRecursivelyFrom(__DIR__.'/../config/anslet.php', 'anslet');

        $this->app->bind(RoleDriver::class, fn () => match (config('anslet.roles.driver')) {
            'custom' => new CustomRoleDriver,
            'spatie' => new SpatieRoleDriver,
            default => throw new LogicException('Set anslet.roles.driver to custom or spatie.'),
        });
    }

    /** @throws BindingResolutionException */
    public function boot(): void
    {
        $this->configureArticleIndex();
        // Resolve desktop identity after cookies and sessions, before the host's auth checks.
        $this->app->make(Kernel::class)->addToMiddlewarePriorityAfter(StartSession::class, DesktopSession::class);
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        RootRedirect::register();
        SectionRoutes::register();
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'anslet');
        Blade::componentNamespace('Anslet\\View\\Components', 'anslet');
        Blade::if('ansletDesktop', fn () => request()->attributes->has(DesktopDevice::class));
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([Doctor::class, IndexKnowledgeBase::class, CloseInactiveTickets::class]);
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('anslet:tickets:close-inactive')->everyFiveMinutes();
                if (config('anslet.mcp.enabled') === true) {
                    $schedule->command('model:prune', ['--model' => [McpConnection::class, McpClient::class]])->daily();
                }
            });

            $this->publishes([
                __DIR__.'/../config/anslet.php' => config_path('anslet.php'),
            ], 'anslet-config');

            // Path repositories can also contain node_modules, local credentials and Wrangler state.
            $worker = [];
            foreach (['.gitignore', 'package.json', 'package-lock.json', 'worker.js', 'worker.test.js', 'wrangler.jsonc', 'README.md'] as $file) {
                $worker[__DIR__.'/../resources/cloudflare/ticket-replies/'.$file] = base_path('cloudflare/anslet-ticket-replies/'.$file);
            }
            $this->publishes($worker, 'anslet-ticket-worker');
        }
    }

    private function configureArticleIndex(): void
    {
        try {
            $driver = KnowledgeBaseStorage::scoutDriver();
        } catch (LogicException) {
            // Leave Artisan available to diagnose invalid storage or search settings.
            return;
        }

        $defaults = config("anslet.knowledge-base.scout.index_settings.$driver");

        if (! $defaults) {
            return;
        }

        $key = "scout.$driver.index-settings";
        $indexes = config($key, []);
        $article = new KnowledgeBaseArticle;

        // Scout accepts model classes and both prefixed and unprefixed index names.
        $name = KnowledgeBaseArticle::class;
        foreach ([$name, $article->getTable(), $article->indexableAs()] as $candidate) {
            if (isset($indexes[$candidate])) {
                $name = $candidate;
                break;
            }
        }

        $indexes[$name] = ($indexes[$name] ?? []) + $defaults;
        config([$key => $indexes]);
    }
}
