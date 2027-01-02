<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportRetriedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportRetryingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportRetryingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\Pipeline;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Send a report back through the pipeline (criterion 23): a `deferred` or
 * `failed` one, or a `triaging` or `filing` one whose job has not touched
 * it for `pipeline.stale_after_minutes`.
 *
 * A report never triaged goes back to triage (a stale `triaging` one is
 * released to `received` first, for the triage job to claim). A triaged
 * one goes to filing: `deferred` and `failed` move to `filing` first, as an
 * approval does; a stale `filing` one is queued again as it is.
 */
final class RetryReportAction extends Action
{
    public const string FIELD = 'report';

    public const string TRIAGE = 'triage';

    public const string FILING = 'filing';

    public function __construct(
        private readonly Repository $config,
        private readonly Pipeline $pipeline,
    ) {}

    /**
     * @throws ValidationException
     */
    protected function handle(ReportModel $report): ReportModel
    {
        ReportRetryingActionEvent::dispatch($report->id, $report->reference);

        try {
            $stage = $this->perform($report);

            $stage === self::TRIAGE
                ? $this->pipeline->dispatchTriage($report)
                : $this->pipeline->dispatchFiling($report);
        } catch (Throwable $exception) {
            ReportRetryingFailedActionEvent::dispatch($exception, $report->id, $report->reference);

            throw $exception;
        }

        ReportRetriedActionEvent::dispatch($report->id, $report->reference, $stage);

        return $report;
    }

    /**
     * Move the report to where its job claims it, and name the stage.
     */
    private function perform(ReportModel $report): string
    {
        $status = $report->status;

        if (! $this->retryable($report)) {
            throw ValidationException::withMessages([self::FIELD => $status->isInFlight()
                ? 'The report is still being processed. Try again once it has stalled for a while.'
                : "A report that is {$status->value} cannot be retried."]);
        }

        $stage = match (true) {
            $status === ReportStatus::Triaging => self::TRIAGE,
            $status === ReportStatus::Filing => self::FILING,
            default => $report->triaged_at === null ? self::TRIAGE : self::FILING,
        };

        $to = match (true) {
            $status === ReportStatus::Triaging => ReportStatus::Received,
            $stage === self::FILING && $status !== ReportStatus::Filing => ReportStatus::Filing,
            default => null,
        };

        if ($to !== null) {
            $claimed = Tables::db()->transaction(fn (): bool => $report->claim($status, $to, ['last_error' => null]));

            if (! $claimed) {
                throw ValidationException::withMessages([self::FIELD => 'The report changed meanwhile. Reload it and try again.']);
            }
        }

        return $stage;
    }

    private function retryable(ReportModel $report): bool
    {
        if (in_array($report->status, [ReportStatus::Deferred, ReportStatus::Failed], true)) {
            return true;
        }

        $minutes = $this->config->get('heckler.pipeline.stale_after_minutes', 15);
        $staleBefore = Carbon::now()->subMinutes(is_numeric($minutes) ? max(0, (int) $minutes) : 15);

        return $report->status->isInFlight() && $report->updated_at !== null && $report->updated_at->lte($staleBefore);
    }
}
