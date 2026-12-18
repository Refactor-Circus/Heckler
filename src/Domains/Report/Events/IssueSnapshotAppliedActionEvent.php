<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * An issue's state was applied to the reports filed against it: `state` is
 * null when the issue was lost (deleted or moved out of the target).
 * `reports` counts the reports updated, `changed` those whose public status
 * moved. No tracker text is carried.
 */
final class IssueSnapshotAppliedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $tracker,
        public string $issueKey,
        public ?IssueStateCategory $state,
        public int $reports,
        public int $changed,
    ) {}
}
