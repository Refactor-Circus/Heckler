<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Sync;

use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * Keeping reports in step with their issues: the Impex channels, the signature validators, the sync flow and the reconcile.
 */
class SyncServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}
