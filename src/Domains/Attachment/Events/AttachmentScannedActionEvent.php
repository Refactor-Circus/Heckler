<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * An attachment's scan settled, once the transaction committed: `clean`,
 * `infected`, `error`, or `unscanned` with no scanner. It carries the ids
 * and the status only.
 */
final class AttachmentScannedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $attachmentId,
        public string $reportId,
        public ScanStatus $status,
    ) {}
}
