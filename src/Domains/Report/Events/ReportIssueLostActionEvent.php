<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A filed report's issue can no longer be read in the target: it was
 * deleted, or moved to another project (criterion 66). The report keeps its
 * status and public status; this is for the inbox, so an admin can look.
 * It fires once, when the issue goes missing, not on every later sync.
 */
final class ReportIssueLostActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $reportId,
        public string $reference,
        public string $tracker,
        public string $issueKey,
    ) {}
}
