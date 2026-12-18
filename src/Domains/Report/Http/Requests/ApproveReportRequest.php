<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Http\Requests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use RefactorCircus\Heckler\Domains\Report\Actions\ApproveReportAction;
use RefactorCircus\Heckler\Domains\Report\Data\ApproveReportData;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Http\Requests\Request;

final class ApproveReportRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('approve', $this->visibleReport());
    }

    public function rules(): array
    {
        return ApproveReportData::rules();
    }

    /**
     * 202: the report is queued for filing.
     */
    public function persist(): JsonResponse
    {
        /** @var Authenticatable $reviewer */
        $reviewer = $this->user();

        $report = app(ApproveReportAction::class)->execute($this->visibleReport(), ApproveReportData::fromValidated($this->validated()), $reviewer);

        return (new ReportResource($report->loadMissing('attachments')))->withInternals()->response()->setStatusCode(202);
    }
}
