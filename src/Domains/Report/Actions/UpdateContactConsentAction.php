<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Report\Data\UpdateContactConsentData;
use RefactorCircus\Heckler\Domains\Report\Events\ReportConsentUpdatedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportConsentUpdatingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportConsentUpdatingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * The reporter gives or withdraws consent to be told about their report,
 * at any time (criterion 24, GDPR Art. 7(3)), and the time is recorded.
 * Only the person who sent the report may change it, whatever abilities
 * anyone else holds, and act-as never applies.
 */
final class UpdateContactConsentAction extends Action
{
    public const string FIELD = 'report';

    /**
     * @throws ValidationException
     */
    protected function handle(ReportModel $report, UpdateContactConsentData $data, Authenticatable $user): ReportModel
    {
        $announced = [$report->id, $report->reference, $data->contactConsent];

        ReportConsentUpdatingActionEvent::dispatch(...$announced);

        try {
            $report = $this->perform($report, $data, $user);
        } catch (Throwable $exception) {
            ReportConsentUpdatingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        ReportConsentUpdatedActionEvent::dispatch($report->id, $report->reference, $report->contact_consent);

        return $report;
    }

    private function perform(ReportModel $report, UpdateContactConsentData $data, Authenticatable $user): ReportModel
    {
        if (! $report->isOwnedBy($user)) {
            throw ValidationException::withMessages([self::FIELD => 'Only the person who sent this report can change whether they are contacted about it.']);
        }

        return Tables::db()->transaction(fn (): ReportModel => tap($report)->update([
            'contact_consent' => $data->contactConsent,
            'contact_consent_at' => Carbon::now(),
        ]));
    }
}
