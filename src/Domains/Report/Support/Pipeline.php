<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Support;

use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/**
 * Where the actions hand a report to the queued pipeline: triage (the
 * retry of a report that was never triaged, or whose triage stalled) and
 * filing (an approval, a retry). Callers call it once their transaction
 * has committed. The jobs carry the report id only.
 *
 * It is resolved from the container, so a test may bind a recording
 * double. Group 6 dispatches `TriageReportJob` and `FileReportJob` here;
 * until then both are no-ops.
 */
class Pipeline
{
    public function dispatchTriage(ReportModel $report): void {}

    public function dispatchFiling(ReportModel $report): void {}
}
