<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use Illuminate\Support\Carbon;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\IssueSnapshotAppliedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\IssueSnapshotApplyingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\IssueSnapshotApplyingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportIssueLostActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportPublicStatusChangedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueSnapshot;
use RefactorCircus\Heckler\Domains\Tracker\Values\TrackerTarget;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Apply an issue's state, as the tracker answered it just now, to every
 * report filed against that issue (criterion 66). Duplicates attached to one
 * issue all follow it. In one transaction, for each `filed` or `resolved`
 * report with that `[tracker, issue_key]`:
 *
 * - `issue_state`, `issue_resolution` and `synced_at` are written, and the
 *   model derives `public_status` again;
 * - a done or cancelled issue moves `filed → resolved` and sets
 *   `resolved_at`; an open one moves `resolved → filed` (a reopen) and
 *   clears it;
 * - a null snapshot (the issue was deleted or moved out of the target) sets
 *   `issue_state = null`: the report keeps its status and public status,
 *   and ReportIssueLostActionEvent fires once for the inbox.
 *
 * Each report whose public status moved dispatches
 * ReportPublicStatusChangedActionEvent. Nothing but the state category and
 * resolution is taken from the tracker: no status name, comment or text
 * (criterion 69). Internal: the sync domain calls it.
 */
final class ApplyIssueSnapshotAction extends Action
{
    /**
     * @return int the number of reports updated
     */
    protected function handle(TrackerTarget $target, string $issueKey, ?IssueSnapshot $snapshot): int
    {
        $announced = [$target->driver, $issueKey, $snapshot instanceof IssueSnapshot];

        IssueSnapshotApplyingActionEvent::dispatch(...$announced);

        try {
            /** @var array{reports: int, changed: list<array{reference: string, from: PublicStatus, to: PublicStatus}>, lost: list<array{id: string, reference: string}>} $result */
            $result = Tables::db()->transaction(fn (): array => $this->apply($target->driver, $issueKey, $snapshot));

            foreach ($result['changed'] as $change) {
                ReportPublicStatusChangedActionEvent::dispatch($change['reference'], $change['from'], $change['to']);
            }

            foreach ($result['lost'] as $lost) {
                ReportIssueLostActionEvent::dispatch($lost['id'], $lost['reference'], $target->driver, $issueKey);
            }
        } catch (Throwable $exception) {
            IssueSnapshotApplyingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        IssueSnapshotAppliedActionEvent::dispatch($target->driver, $issueKey, $snapshot?->state, $result['reports'], count($result['changed']));

        return $result['reports'];
    }

    /**
     * @return array{reports: int, changed: list<array{reference: string, from: PublicStatus, to: PublicStatus}>, lost: list<array{id: string, reference: string}>}
     */
    private function apply(string $tracker, string $issueKey, ?IssueSnapshot $snapshot): array
    {
        $reports = ReportModel::query()
            ->where('tracker', $tracker)
            ->where('issue_key', $issueKey)
            ->whereIn('status', ReportStatus::values([ReportStatus::Filed, ReportStatus::Resolved]))
            ->lockForUpdate()
            ->get();

        $now = Carbon::now();
        $changed = [];
        $lost = [];

        foreach ($reports as $report) {
            $from = $report->public_status;

            if ($snapshot instanceof IssueSnapshot) {
                $this->follow($report, $snapshot, $now);
            } else {
                if ($report->issue_state !== null) {
                    $lost[] = ['id' => $report->id, 'reference' => $report->reference];
                }

                $report->issue_state = null;
            }

            $report->synced_at = $now;
            $report->save();

            if ($report->public_status !== $from) {
                $changed[] = ['reference' => $report->reference, 'from' => $from, 'to' => $report->public_status];
            }
        }

        return ['reports' => $reports->count(), 'changed' => $changed, 'lost' => $lost];
    }

    private function follow(ReportModel $report, IssueSnapshot $snapshot, Carbon $now): void
    {
        $report->issue_state = $snapshot->state;
        $report->issue_resolution = $snapshot->resolution;

        // Jira answers a moved (renamed) issue by its old key with the new
        // one; following it keeps later webhooks, which name the new key,
        // matching these reports.
        $report->issue_key = $snapshot->key;
        $report->issue_url = $snapshot->url ?? $report->issue_url;

        if ($snapshot->state->isClosed() && $report->status === ReportStatus::Filed) {
            $report->status = ReportStatus::Resolved;
            $report->resolved_at = $now;
        } elseif (! $snapshot->state->isClosed() && $report->status === ReportStatus::Resolved) {
            $report->status = ReportStatus::Filed;
            $report->resolved_at = null;
        }
    }
}
