<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Sync\Actions;

use RefactorCircus\Heckler\Domains\Report\Actions\ApplyIssueSnapshotAction;
use RefactorCircus\Heckler\Domains\Sync\Events\IssueSyncedActionEvent;
use RefactorCircus\Heckler\Domains\Sync\Events\IssueSyncingActionEvent;
use RefactorCircus\Heckler\Domains\Sync\Events\IssueSyncingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerException;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Heckler\Domains\Tracker\Values\TrackerTarget;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Re-read one issue through `Tracker::find()`, the only source of truth,
 * and have every report filed against it follow it (criteria 65, 66). A
 * webhook only names the issue: nothing from its payload (status, project,
 * text) reaches here, so a forged, replayed, stale or out-of-order delivery
 * can only cause a re-read of the issue's current state.
 *
 * It reads the issue exactly once. The reports are updated by the report
 * domain's ApplyIssueSnapshotAction, in one transaction. Internal: the
 * webhook flow and `heckler:sync` call it.
 */
final class SyncIssueAction extends Action
{
    public function __construct(
        private readonly TrackerManager $trackers,
        private readonly ApplyIssueSnapshotAction $apply,
    ) {}

    /**
     * @return int the number of reports updated
     *
     * @throws TrackerException when the tracker cannot be read (a rate limit included); no report changes then
     */
    protected function handle(TrackerTarget $target, string $key): int
    {
        IssueSyncingActionEvent::dispatch($target->driver, $key);

        try {
            $snapshot = $this->trackers->driver($target->driver)->find($key);

            /** @var int $reports */
            $reports = $this->apply->execute($target, $key, $snapshot);
        } catch (Throwable $exception) {
            IssueSyncingFailedActionEvent::dispatch($exception, $target->driver, $key);

            throw $exception;
        }

        IssueSyncedActionEvent::dispatch($target->driver, $key, $snapshot !== null, $snapshot?->state, $reports);

        return $reports;
    }
}
