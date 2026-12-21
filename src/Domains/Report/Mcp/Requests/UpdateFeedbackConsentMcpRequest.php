<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Requests;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Heckler\Domains\Report\Actions\UpdateContactConsentAction;
use RefactorCircus\Heckler\Domains\Report\Data\UpdateContactConsentData;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Heckler\Mcp\Requests\Request;

/**
 * Consent is the signed-in user's own, on their own report: no argument
 * names another person.
 */
final class UpdateFeedbackConsentMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return parent::authorize()
            && $this->allows('updateConsent', $this->visibleReport())
            // Authorization off skips the policy; consent stays the sender's.
            && $this->visibleReport()->isOwnedBy($this->user());
    }

    protected function rules(): array
    {
        return ['report' => ['required', 'string'], ...UpdateContactConsentData::rules()];
    }

    protected function handle(array $validated): ResponseFactory
    {
        /** @var Authenticatable $user */
        $user = $this->user();

        $report = app(UpdateContactConsentAction::class)->execute($this->visibleReport(), UpdateContactConsentData::fromValidated($validated), $user);

        return (new ReportResource($report->loadMissing('attachments')))->toStructuredResponse();
    }
}
