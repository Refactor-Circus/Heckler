<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Heckler\Domains\Report\Actions\DismissReportAction;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Http\Requests\Request;

final class DismissReportRequest extends Request
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('dismiss', $this->visibleReport());
    }

    public function rules(): array
    {
        return DismissReportAction::rules();
    }

    public function persist(): JsonResponse
    {
        $reason = $this->validated('reason');
        $publicNote = $this->validated('public_note');

        $report = app(DismissReportAction::class)->execute(
            $this->visibleReport(),
            is_string($reason) ? $reason : null,
            is_string($publicNote) ? $publicNote : null,
        );

        return (new ReportResource($report->loadMissing('attachments')))->withInternals()->response();
    }
}
