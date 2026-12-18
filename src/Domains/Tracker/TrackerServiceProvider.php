<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker;

use Illuminate\Contracts\Foundation\Application;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The issue tracker contract, its capabilities, the manager and drivers, the values, IssueBody and the renderers.
 */
class TrackerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Code-level state only: the registered drivers.
        $this->app->singleton(TrackerManager::class);

        // Resolved anew on every make, so the configured driver is read per call.
        $this->app->bind(Tracker::class, fn (Application $app): Tracker => $app->make(TrackerManager::class)->driver());
    }

    public function boot(): void {}
}
