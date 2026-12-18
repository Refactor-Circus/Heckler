<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Sync\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * An issue is about to be read again from its tracker, so the reports filed
 * against it can follow it.
 */
final class IssueSyncingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $tracker,
        public string $issueKey,
    ) {}
}
