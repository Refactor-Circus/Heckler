<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A report was filed: as a new issue, as a comment on the open issue it
 * duplicates, or found already filed by its idempotency key (nothing
 * written). Ids, the reference and the issue key only (criterion 25).
 */
final class ReportFiledActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $reportId,
        public string $reference,
        public TriageOutcome $outcome,
        public string $tracker,
        public string $issueKey,
        public bool $alreadyFiled,
    ) {}
}
