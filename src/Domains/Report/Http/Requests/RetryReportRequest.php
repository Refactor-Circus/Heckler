<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Heckler\Domains\Report\Actions\RetryReportAction;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Http\Requests\Request;

final class RetryReportRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('retry', $this->visibleReport());
    }

    /**
     * 202: the report is queued again.
     */
    public function persist(): JsonResponse
    {
        $report = app(RetryReportAction::class)->execute($this->visibleReport());

        return (new ReportResource($report->loadMissing('attachments')))->withInternals()->response()->setStatusCode(202);
    }
}
