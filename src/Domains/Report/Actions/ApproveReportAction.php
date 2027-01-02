<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Report\Data\ApproveReportData;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Heckler\Domains\Report\Events\ReportApprovedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportApprovingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportApprovingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\Pipeline;
use RefactorCircus\Heckler\Domains\Report\Support\PublicNote;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Services\NullTracker;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

/**
 * A person approves a report for filing (criterion 18): from
 * `awaiting_review`, `flagged`, `deferred` or `failed`, while filing is
 * allowed (`heckler.filing.enabled`, the `filing` switch, a tracker other
 * than `null`). The reviewer may override the type, summary, priority and
 * the decision; the decision filing acts on is stored in `decision`. The
 * report moves to `filing` and its filing job is queued.
 */
final class ApproveReportAction extends Action
{
    public const string FIELD = 'report';

    public function __construct(
        private readonly Heckler $heckler,
        private readonly PublicNote $publicNote,
        private readonly Pipeline $pipeline,
    ) {}

    /**
     * @throws ValidationException
     */
    protected function handle(ReportModel $report, ApproveReportData $data, Authenticatable $reviewer): ReportModel
    {
        $announced = [$report->id, $report->reference, $data->decision?->value];

        ReportApprovingActionEvent::dispatch(...$announced);

        try {
            $report = $this->perform($report, $data, $reviewer);

            $this->pipeline->dispatchFiling($report);
        } catch (Throwable $exception) {
            ReportApprovingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        ReportApprovedActionEvent::dispatch($report->id, $report->reference);

        return $report;
    }

    private function perform(ReportModel $report, ApproveReportData $data, Authenticatable $reviewer): ReportModel
    {
        $from = $report->status;

        if (! in_array($from, ReportStatus::approvable(), true)) {
            throw ValidationException::withMessages([self::FIELD => "A report that is {$from->value} cannot be approved."]);
        }

        $this->guardFilingAllowed($reviewer);

        $reviewerMorph = ReportModel::morphOf($reviewer);

        $attributes = array_filter([
            'type' => $data->type,
            'summary' => $data->summary,
            'priority' => $data->priority,
            'public_note' => $this->publicNote->prepare($data->publicNote),
        ], fn (mixed $value): bool => $value !== null);

        $claimed = Tables::db()->transaction(fn (): bool => $report->claim($from, ReportStatus::Filing, [
            ...$attributes,
            'decision' => $this->decision($report, $data),
            'reviewed_by_type' => $reviewerMorph['type'],
            'reviewed_by_id' => $reviewerMorph['id'],
            'reviewed_at' => Carbon::now(),
            'last_error' => null,
        ]));

        if (! $claimed) {
            throw ValidationException::withMessages([self::FIELD => 'The report changed while you were reviewing it. Reload it and try again.']);
        }

        return $report;
    }

    /**
     * @throws ValidationException
     */
    private function guardFilingAllowed(Authenticatable $reviewer): void
    {
        if (! app(PackageRegistry::class)->get('heckler')->active('filing') || ! $this->heckler->allows(Heckler::FILING, $reviewer)) {
            throw ValidationException::withMessages([self::FIELD => 'Filing to the issue tracker is turned off, so the report cannot be approved.']);
        }

        if (app(Tracker::class)->name() === NullTracker::NAME) {
            throw ValidationException::withMessages([self::FIELD => 'No issue tracker is configured, so the report cannot be filed.']);
        }
    }

    /**
     * The decision filing acts on: the reviewer's, else the one triage
     * stored, else `new`.
     *
     * @return array{outcome: string, duplicate_of: string|null, related_to: string|null, by: string}
     */
    private function decision(ReportModel $report, ApproveReportData $data): array
    {
        $stored = $report->decision;

        if ($data->decision === null) {
            return $stored === null
                ? ['outcome' => TriageOutcome::New->value, 'duplicate_of' => null, 'related_to' => null, 'by' => 'review']
                : [...$stored, 'by' => 'review'];
        }

        $duplicate = $data->decision === TriageOutcome::Duplicate;

        return [
            'outcome' => $data->decision->value,
            'duplicate_of' => $duplicate ? $data->duplicateOf : null,
            // A related issue triage found still applies to a new issue.
            'related_to' => $duplicate ? null : ($stored['related_to'] ?? null),
            'by' => 'review',
        ];
    }
}
