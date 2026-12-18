<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * An admin is dismissing a report. The reason is the admin's own note for
 * the audit log; the public note is never carried.
 */
final class ReportDismissingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $reportId,
        public string $reference,
        public ?string $reason,
    ) {}
}
