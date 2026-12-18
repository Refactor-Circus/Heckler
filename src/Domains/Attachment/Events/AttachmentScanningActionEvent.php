<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * An attachment is about to be scanned. It carries the ids only.
 */
final class AttachmentScanningActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $attachmentId,
        public string $reportId,
    ) {}
}
