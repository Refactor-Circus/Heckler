<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * Triage advised on a report: the reference, the outcome, the issue keys
 * and the classification. Never the summary or reasoning, which may repeat
 * the report's text (criterion 25).
 */
final class ReportTriagedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ?string $reference,
        public string $outcome,
        public ?string $duplicateOf,
        public ?string $relatedTo,
        public ?string $type,
        public ?string $sentiment,
        public ?string $priority,
        public string $flag,
        public bool $triaged,
    ) {}
}
