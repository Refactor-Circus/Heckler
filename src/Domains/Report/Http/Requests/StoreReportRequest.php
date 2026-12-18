<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Http\Requests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use RefactorCircus\Heckler\Domains\Report\Actions\SubmitReportAction;
use RefactorCircus\Heckler\Domains\Report\Data\SubmitReportData;
use RefactorCircus\Heckler\Domains\Report\Exceptions\SubmissionsClosedException;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Domains\Report\Support\Submissions;
use RefactorCircus\Heckler\Http\Requests\Request;

final class StoreReportRequest extends Request
{
    /**
     * A signed-in user, Heckler's `feedback` and `submit` switches and
     * `heckler.submissions.enabled` (else 403 saying feedback is off),
     * then `create` on the report policy.
     *
     * @throws SubmissionsClosedException
     */
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        if (! Submissions::open($this->user())) {
            throw SubmissionsClosedException::make();
        }

        return $this->allows('create', ReportModel::class);
    }

    public function rules(): array
    {
        return SubmitReportData::rules();
    }

    public function persist(): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $this->user();

        $report = app(SubmitReportAction::class)->execute(SubmitReportData::fromValidated($this->validated()), $user);

        return (new ReportResource($report->load('attachments')))->response()->setStatusCode(201);
    }
}
