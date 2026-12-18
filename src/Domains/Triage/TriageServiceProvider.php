<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage;

use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * The triage agent, its one read-only search tool and the decision it gives.
 */
class TriageServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}
