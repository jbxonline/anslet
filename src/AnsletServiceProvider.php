<?php

namespace Anslet;

use Anslet\Console\IndexKnowledgeBase;
use Anslet\Models\KnowledgeBaseArticle;
use Illuminate\Support\ServiceProvider;

class AnsletServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->replaceConfigRecursivelyFrom(__DIR__.'/../config/anslet.php', 'anslet');
    }

    public function boot(): void
    {
        $this->configureArticleIndex();
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'anslet');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([IndexKnowledgeBase::class]);

            $this->publishes([
                __DIR__.'/../config/anslet.php' => config_path('anslet.php'),
            ], 'anslet-config');
        }
    }

    private function configureArticleIndex(): void
    {
        $driver = config('anslet.knowledge_base.scout.driver') ?? config('scout.driver');
        $defaults = config("anslet.knowledge_base.scout.index_settings.$driver");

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
