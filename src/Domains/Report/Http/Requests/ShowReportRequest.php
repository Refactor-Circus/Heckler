<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\Heckler\Domains\Report\Actions\ShowReportAction;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Http\Requests\Request;

final class ShowReportRequest extends Request
{
    /**
     * Its sender or a `view-any` holder; anyone else gets 404.
     */
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('view', $this->visibleReport());
    }

    public function persist(): JsonResponse
    {
        $report = app(ShowReportAction::class)->execute($this->visibleReport());

        return (new ReportResource($report))->withInternals($this->allows('viewAny', ReportModel::class))->response();
    }
}
