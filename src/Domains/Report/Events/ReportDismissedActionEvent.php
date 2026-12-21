<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A report was dismissed. The reporter is told (criterion 77) when it
 * carries a public note and they consented; the note itself is read from
 * the report, never carried here.
 */
final class ReportDismissedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $reportId,
        public string $reference,
        public PublicStatus $from,
        public PublicStatus $to,
        public bool $hasPublicNote,
    ) {}
}
