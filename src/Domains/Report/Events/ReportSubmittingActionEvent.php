<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A report is about to be stored. It carries the chosen type and counts,
 * never the message, metadata, page or reporter (criterion 25).
 */
final class ReportSubmittingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $type,
        public bool $contactConsent,
        public int $attachmentCount,
    ) {}
}
