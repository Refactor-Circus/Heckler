<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Listeners;

use Illuminate\Contracts\Config\Repository;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportSubmittedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\Pipeline;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Start the pipeline for a new report (criterion 16): queue its triage,
 * after commit, while `triage.enabled` is on or its type files. With
 * neither, or with the `feedback` switch off, the report rests at
 * `received` in the inbox. It never waits on attachment scans; filing
 * does.
 */
final readonly class StartReportPipeline
{
    public function __construct(
        private Pipeline $pipeline,
        private Heckler $heckler,
        private Repository $config,
    ) {}

    public function handle(ReportSubmittedActionEvent $event): void
    {
        $report = ReportModel::query()->find($event->reportId);

        if (! $report instanceof ReportModel || $report->status !== ReportStatus::Received || ! $this->heckler->allows(Heckler::FEEDBACK, null)) {
            return;
        }

        $files = (bool) $this->config->get("heckler.types.{$report->type}.file", true);

        if (app(PackageRegistry::class)->get('heckler')->active('triage') || $files) {
            $this->pipeline->dispatchTriage($report);
        }
    }
}
