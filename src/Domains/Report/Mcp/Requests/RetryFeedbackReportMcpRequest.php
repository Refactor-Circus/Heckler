<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Heckler\Domains\Report\Actions\RetryReportAction;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Mcp\Requests\Request;

final class RetryFeedbackReportMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('retry', $this->visibleReport());
    }

    protected function rules(): array
    {
        return ['report' => ['required', 'string']];
    }

    protected function handle(array $validated): ResponseFactory
    {
        $report = app(RetryReportAction::class)->execute($this->visibleReport());

        return (new ReportResource($report->loadMissing('attachments')))->withInternals()->toStructuredResponse();
    }
}
