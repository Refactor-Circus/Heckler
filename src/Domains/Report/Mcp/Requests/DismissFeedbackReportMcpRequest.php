<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Heckler\Domains\Report\Actions\DismissReportAction;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Mcp\Requests\Request;

final class DismissFeedbackReportMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize() && $this->allows('dismiss', $this->visibleReport());
    }

    protected function rules(): array
    {
        return ['report' => ['required', 'string'], ...DismissReportAction::rules()];
    }

    protected function handle(array $validated): ResponseFactory
    {
        $reason = $validated['reason'] ?? null;
        $publicNote = $validated['public_note'] ?? null;

        $report = app(DismissReportAction::class)->execute(
            $this->visibleReport(),
            is_string($reason) ? $reason : null,
            is_string($publicNote) ? $publicNote : null,
        );

        return (new ReportResource($report->loadMissing('attachments')))->withInternals()->toStructuredResponse();
    }
}
