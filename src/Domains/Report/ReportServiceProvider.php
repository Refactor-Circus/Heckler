<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report;

use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * Feedback reports: the model, its actions and events, the HTTP API, the MCP requests, the pipeline jobs, notifications and console commands.
 */
class ReportServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}
