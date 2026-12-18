<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * The reconcile is asking which filed reports' issues are due a re-read.
 */
final class StaleIssueKeysListingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $tracker,
        public int $staleAfterMinutes,
        public int $limit,
    ) {}
}
