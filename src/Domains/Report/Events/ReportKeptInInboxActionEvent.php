<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * Triage kept a report of a type that does not file (a question, praise)
 * in the inbox, where it rests at `filed` with no issue (criteria 12,
 * 12a; decision Q-6). A host routes such reports from here, to support
 * say, by loading the report by its reference. It carries the reference
 * and the type only.
 */
final class ReportKeptInInboxActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $reference,
        public string $type,
    ) {}
}
