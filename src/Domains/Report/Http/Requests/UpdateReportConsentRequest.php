<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Http\Requests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use RefactorCircus\Heckler\Domains\Report\Actions\UpdateContactConsentAction;
use RefactorCircus\Heckler\Domains\Report\Data\UpdateContactConsentData;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Http\Requests\Request;

final class UpdateReportConsentRequest extends Request
{
    /**
     * The report's sender only (`updateConsent`); a stranger gets 404, a
     * `view-any` holder 403.
     */
    public function authorize(): bool
    {
        return parent::authorize()
            && $this->allows('updateConsent', $this->visibleReport())
            // Authorization off skips the policy; consent stays the sender's.
            && $this->visibleReport()->isOwnedBy($this->user());
    }

    public function rules(): array
    {
        return UpdateContactConsentData::rules();
    }

    public function persist(): JsonResponse
    {
        /** @var Authenticatable $user */
        $user = $this->user();

        $report = app(UpdateContactConsentAction::class)->execute($this->visibleReport(), UpdateContactConsentData::fromValidated($this->validated()), $user);

        return (new ReportResource($report->loadMissing('attachments')))->response();
    }
}
