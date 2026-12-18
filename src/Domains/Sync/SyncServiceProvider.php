<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Sync;

use RefactorCircus\Heckler\Domains\Sync\Console\Commands\SyncCommand;
use RefactorCircus\Heckler\Domains\Sync\Flows\SyncIssueFlow;
use RefactorCircus\Heckler\Domains\Sync\Support\ChannelRegistrar;
use RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * Keeping reports in step with their issues: the Impex channels, the signature validators, the sync flow and the reconcile.
 */
class SyncServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // It remembers the channel it merged, so registering again replaces
        // its own and never a host's.
        $this->app->singletonIf(ChannelRegistrar::class);

        // Behind `heckler.impex.enabled` (criterion 85); off, the reconcile
        // is the only sync.
        $this->app->afterResolving(FlowRegistry::class, function (FlowRegistry $flows): void {
            if ($this->package()->flag('impex.enabled', true) && ! $flows->has(SyncIssueFlow::SLUG)) {
                $flows->register(SyncIssueFlow::SLUG, SyncIssueFlow::class);
            }
        });
    }

    public function boot(): void
    {
        // Reads config only: a driver that is unknown or not configured yet
        // registers no channel and fails only when it is used.
        $this->app->make(ChannelRegistrar::class)->register();

        if ($this->app->runningInConsole()) {
            $this->commands([SyncCommand::class]);
        }
    }
}
