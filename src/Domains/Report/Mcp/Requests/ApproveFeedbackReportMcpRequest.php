<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Requests;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Heckler\Domains\Report\Actions\ApproveReportAction;
use RefactorCircus\Heckler\Domains\Report\Data\ApproveReportData;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Mcp\Requests\Request;

final class ApproveFeedbackReportMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('approve', $this->visibleReport());
    }

    protected function rules(): array
    {
        return ['report' => ['required', 'string'], ...ApproveReportData::rules()];
    }

    protected function handle(array $validated): ResponseFactory
    {
        /** @var Authenticatable $reviewer */
        $reviewer = $this->user();

        $report = app(ApproveReportAction::class)->execute($this->visibleReport(), ApproveReportData::fromValidated($validated), $reviewer);

        return (new ReportResource($report->loadMissing('attachments')))->withInternals()->toStructuredResponse();
    }
}
