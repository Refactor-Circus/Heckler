<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Sync\Flows\Steps;

use RefactorCircus\Heckler\Domains\Sync\Actions\SyncIssueAction;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;

/**
 * The one step of `heckler-sync-issue`: sync the issue on the named
 * tracker. Step arguments are stored by Impex, so they are plain strings;
 * the target is built here from config.
 */
final class SyncIssueStep
{
    public function __construct(
        private readonly TrackerManager $trackers,
        private readonly SyncIssueAction $sync,
    ) {}

    public function execute(string $driver, string $issueKey): int
    {
        /** @var int $reports */
        $reports = $this->sync->execute($this->trackers->driver($driver)->target(), $issueKey);

        return $reports;
    }
}
