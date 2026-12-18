<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * Triage is starting on a report. It carries the report's reference and
 * the reporter's type, never the message or the page (criterion 25).
 */
final class ReportTriagingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ?string $reference,
        public string $type,
    ) {}
}
