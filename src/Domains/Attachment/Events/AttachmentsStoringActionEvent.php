<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * Files are about to be stored for a report. It carries the report's id
 * and how many files came, never their names or contents.
 */
final class AttachmentsStoringActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $reportId,
        public int $count,
    ) {}
}
