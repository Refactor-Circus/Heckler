<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker;

use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The issue tracker contract, its capabilities, the manager and drivers, the values, IssueBody and the renderers.
 */
class TrackerServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}
