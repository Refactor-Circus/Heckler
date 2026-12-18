<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler;

use Illuminate\Support\ServiceProvider;
use RefactorCircus\Heckler\Console\Commands\HecklerCommand;

class HecklerServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/heckler.php', 'heckler');

        $this->app->singleton(Heckler::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/heckler.php');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'heckler');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/heckler.php' => config_path('heckler.php'),
        ], ['heckler', 'heckler-config']);

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/heckler'),
        ], ['heckler', 'heckler-views']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['heckler', 'heckler-migrations']);

        $this->commands([
            HecklerCommand::class,
        ]);
    }
}
