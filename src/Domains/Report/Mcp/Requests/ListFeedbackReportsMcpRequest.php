<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Heckler\Domains\Report\Actions\ListReportsAction;
use RefactorCircus\Heckler\Domains\Report\Data\ListReportsData;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Mcp\Requests\Request;

final class ListFeedbackReportsMcpRequest extends Request
{
    /**
     * The caller's own reports need no ability; everyone's (`all`), and
     * the filters on what only the inbox shows, need `view-any`.
     */
    protected function authorize(): bool
    {
        return parent::authorize()
            && (! ListReportsData::needsViewAny($this->all()) || $this->allows('viewAny', ReportModel::class));
    }

    protected function rules(): array
    {
        return ListReportsData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $data = ListReportsData::fromValidated($validated);
        $internals = $this->allows('viewAny', ReportModel::class);

        $page = app(ListReportsAction::class)->execute($data, $data->all ? null : $this->user())
            ->through(fn (ReportModel $report): ReportResource => (new ReportResource($report))->withInternals($internals));

        return ReportResource::collection($page)->toStructuredResponse();
    }
}
