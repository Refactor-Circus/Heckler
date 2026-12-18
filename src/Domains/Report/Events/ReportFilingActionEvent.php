<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A report is being written to the tracker, as the decision says: `new`,
 * or a `duplicate` of the given issue. Ids, the reference and keys only
 * (criterion 25).
 */
final class ReportFilingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $reportId,
        public string $reference,
        public string $decision,
        public ?string $duplicateOf,
    ) {}
}
