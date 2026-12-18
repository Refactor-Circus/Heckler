<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage;

use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Heckler\Domains\Triage\Agents\HecklerTriageAgent;
use RefactorCircus\Heckler\Domains\Triage\Contracts\Triager;
use RefactorCircus\Heckler\Domains\Triage\Services\AgentTriager;
use RefactorCircus\Heckler\Domains\Triage\Tools\SearchOpenIssuesTool;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The triage agent, its one read-only search tool and the decision it gives.
 */
class TriageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Triager::class, AgentTriager::class);

        // A fresh search per run, so its candidate keys are this run's.
        $this->app->bind(SearchOpenIssuesTool::class);

        // Registered by name so Cortex lists the agent and serves its prompt
        // overrides, whichever provider registers first. Off, the agent runs
        // with the prompt it declares.
        $this->app->afterResolving(AgentRegistry::class, function (AgentRegistry $agents): void {
            if ($this->package()->flag('cortex.enabled', true) && ! $agents->has(HecklerTriageAgent::NAME)) {
                $agents->register(HecklerTriageAgent::NAME, HecklerTriageAgent::class);
            }
        });
    }

    public function boot(): void {}
}
