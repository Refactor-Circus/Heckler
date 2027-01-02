<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `StoreAttachmentsAction` threw after it announced
 * `AttachmentsStoringActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class AttachmentsStoringFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $reportId,
        public int $count,
    ) {}
}
