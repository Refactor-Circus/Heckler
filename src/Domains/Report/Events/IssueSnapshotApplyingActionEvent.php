<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * The state an issue was just read in is about to be applied to every report
 * filed against it. It carries the tracker and the issue key only.
 */
final class IssueSnapshotApplyingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $tracker,
        public string $issueKey,
        public bool $found,
    ) {}
}
