<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Support;

use Illuminate\Contracts\Config\Repository;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;

/**
 * Derive what a reporter is told from where the report is (criterion 7):
 *
 * - unfiled: `received`, or `under_review` once triaged or waiting for a
 *   person (`awaiting_review`, `flagged`, `filing`);
 * - `dismissed`: `closed`;
 * - filed with an issue: the issue's state through `heckler.public_status.map`;
 * - filed with no issue (a type that stays in the inbox): `completed`.
 *
 * The public status is never typed in: the model sets it on every save and
 * `ReportModel::claim()` with every status it writes.
 */
final readonly class PublicStatusResolver
{
    /**
     * The map `heckler.public_status.map` falls back to, entry by entry.
     *
     * @var array<string, PublicStatus>
     */
    public const array DEFAULT_MAP = [
        'triage' => PublicStatus::UnderReview,
        'backlog' => PublicStatus::Planned,
        'unstarted' => PublicStatus::Planned,
        'started' => PublicStatus::InProgress,
        'done' => PublicStatus::Completed,
        'cancelled' => PublicStatus::Closed,
    ];

    public function __construct(
        private Repository $config,
    ) {}

    /**
     * The public status of a report, at its own status or at the one it is
     * about to move to.
     */
    public function forReport(ReportModel $report, ?ReportStatus $status = null): PublicStatus
    {
        $current = $report->getAttribute('public_status');

        return $this->resolve(
            status: $status ?? $report->status,
            triaged: $report->triaged_at !== null,
            hasIssue: $report->issue_key !== null,
            issueState: $report->issue_state,
            current: $current instanceof PublicStatus ? $current : null,
        );
    }

    /**
     * A filed report whose issue was lost (deleted or moved out of the
     * target, so its state is unknown) keeps the public status it had.
     */
    public function resolve(ReportStatus $status, bool $triaged = false, bool $hasIssue = false, ?IssueStateCategory $issueState = null, ?PublicStatus $current = null): PublicStatus
    {
        if ($status === ReportStatus::Dismissed) {
            return PublicStatus::Closed;
        }

        if ($status->isFiled()) {
            if (! $hasIssue) {
                return PublicStatus::Completed;
            }

            if ($issueState === null) {
                return $current ?? PublicStatus::UnderReview;
            }

            return $this->forIssueState($issueState);
        }

        return match (true) {
            in_array($status, [ReportStatus::AwaitingReview, ReportStatus::Flagged, ReportStatus::Filing], true), $triaged => PublicStatus::UnderReview,
            default => PublicStatus::Received,
        };
    }

    /**
     * The public status an issue in this state gives, through
     * `heckler.public_status.map`. An entry the host left out or set to an
     * unknown status uses the default.
     */
    public function forIssueState(IssueStateCategory $state): PublicStatus
    {
        $mapped = $this->config->get('heckler.public_status.map.'.$state->value);
        $status = is_string($mapped) ? PublicStatus::tryFrom($mapped) : null;

        return $status ?? self::DEFAULT_MAP[$state->value];
    }
}
