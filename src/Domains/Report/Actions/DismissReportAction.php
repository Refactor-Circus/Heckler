<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportDismissedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportDismissingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportDismissingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\PublicNote;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Close a report without filing it (criterion 22): from any status that
 * may move to `dismissed`, which makes its public status `closed`. A filed
 * report is closed through its issue instead; one a job holds (`triaging`,
 * `filing`) is refused until the job lets go.
 *
 * The reason is the admin's own, for the audit log; the public note is the
 * one the reporter is sent (criterion 77).
 */
final class DismissReportAction extends Action
{
    public const string FIELD = 'report';

    public const int MAX_REASON_LENGTH = 255;

    public function __construct(
        private readonly PublicNote $publicNote,
    ) {}

    /**
     * The rules of the dismiss input both surfaces take (`reason`,
     * `public_note`); the action checks the same lengths itself.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'reason' => ['sometimes', 'nullable', 'string', 'max:'.self::MAX_REASON_LENGTH],
            'public_note' => ['sometimes', 'nullable', 'string', 'max:'.PublicNote::MAX_LENGTH],
        ];
    }

    /**
     * @throws ValidationException
     */
    protected function handle(ReportModel $report, ?string $reason = null, ?string $publicNote = null): ReportModel
    {
        $announced = [$report->id, $report->reference, $reason];

        ReportDismissingActionEvent::dispatch(...$announced);

        try {
            $from = $report->public_status;
            $report = $this->perform($report, $reason, $publicNote);
        } catch (Throwable $exception) {
            ReportDismissingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        ReportDismissedActionEvent::dispatch($report->id, $report->reference, $from, $report->public_status, $report->public_note !== null);

        return $report;
    }

    private function perform(ReportModel $report, ?string $reason, ?string $publicNote): ReportModel
    {
        $status = $report->status;

        if ($status->isFiled()) {
            throw ValidationException::withMessages([self::FIELD => 'A filed report cannot be dismissed; close its issue instead.']);
        }

        if (! $status->canTransitionTo(ReportStatus::Dismissed)) {
            throw ValidationException::withMessages([self::FIELD => $status === ReportStatus::Dismissed
                ? 'The report is already dismissed.'
                : 'The report is being processed. Try again in a few minutes.']);
        }

        if ($reason !== null && mb_strlen($reason) > self::MAX_REASON_LENGTH) {
            throw ValidationException::withMessages(['reason' => 'The reason may be at most '.self::MAX_REASON_LENGTH.' characters.']);
        }

        if ($publicNote !== null && mb_strlen(trim($publicNote)) > PublicNote::MAX_LENGTH) {
            throw ValidationException::withMessages(['public_note' => 'The public note may be at most '.PublicNote::MAX_LENGTH.' characters.']);
        }

        $note = $this->publicNote->prepare($publicNote);

        $claimed = Tables::db()->transaction(fn (): bool => $report->claim(
            $status,
            ReportStatus::Dismissed,
            $note === null ? [] : ['public_note' => $note],
        ));

        if (! $claimed) {
            throw ValidationException::withMessages([self::FIELD => 'The report changed meanwhile. Reload it and try again.']);
        }

        return $report;
    }
}
