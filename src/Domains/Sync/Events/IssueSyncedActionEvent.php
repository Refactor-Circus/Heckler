<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Sync\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * An issue was read again and its reports follow it. `found` is false, and
 * `state` null, when the tracker no longer has it in the target. No tracker
 * text is carried.
 */
final class IssueSyncedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $tracker,
        public string $issueKey,
        public bool $found,
        public ?IssueStateCategory $state,
        public int $reports,
    ) {}
}
