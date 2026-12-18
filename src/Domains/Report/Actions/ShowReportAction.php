<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use RefactorCircus\Heckler\Domains\Report\Events\ReportShowingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportShownActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Keystone\Actions\Action;

/**
 * Show a report, with its attachments (criterion 28).
 */
final class ShowReportAction extends Action
{
    protected function handle(ReportModel $report): ReportModel
    {
        ReportShowingActionEvent::dispatch($report->id, $report->reference);

        $result = $this->perform($report);

        ReportShownActionEvent::dispatch($report->id, $report->reference);

        return $result;
    }

    private function perform(ReportModel $report): ReportModel
    {
        return $report->loadMissing('attachments');
    }
}
