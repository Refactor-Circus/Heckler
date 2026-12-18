<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Support;

use RefactorCircus\Heckler\Domains\Report\Jobs\FileReportJob;
use RefactorCircus\Heckler\Domains\Report\Jobs\TriageReportJob;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/**
 * Where a report is handed to the queued pipeline: triage (a new report,
 * or the retry of one that was never triaged) and filing (an approval, a
 * retry, triage in `auto` mode). The jobs are queued once the surrounding
 * transaction commits, on `heckler.pipeline.connection` and `.queue`, and
 * carry the report's id only (criterion 25).
 *
 * It is resolved from the container, so a test may bind a recording
 * double (`fakePipeline()`).
 */
class Pipeline
{
    public function dispatchTriage(ReportModel $report): void
    {
        TriageReportJob::dispatch($report->id)->afterCommit();
    }

    public function dispatchFiling(ReportModel $report): void
    {
        FileReportJob::dispatch($report->id)->afterCommit();
    }
}
