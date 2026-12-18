<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Heckler\Domains\Report\Actions\ShowReportAction;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Mcp\Requests\Request;

final class ShowFeedbackReportMcpRequest extends Request
{
    /**
     * Its sender or a `view-any` holder; anyone else is told it was not found.
     */
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('view', $this->visibleReport());
    }

    protected function rules(): array
    {
        return ['report' => ['required', 'string']];
    }

    protected function handle(array $validated): ResponseFactory
    {
        $report = app(ShowReportAction::class)->execute($this->visibleReport());

        return (new ReportResource($report))->withInternals($this->allows('viewAny', ReportModel::class))->toStructuredResponse();
    }
}
