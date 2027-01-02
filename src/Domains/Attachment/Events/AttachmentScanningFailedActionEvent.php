<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ScanAttachmentAction` threw after it announced
 * `AttachmentScanningActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class AttachmentScanningFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $attachmentId,
        public string $reportId,
    ) {}
}
