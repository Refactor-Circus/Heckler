<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `SubmitReportAction` threw after it announced
 * `ReportSubmittingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class ReportSubmittingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $type,
        public bool $contactConsent,
        public int $attachmentCount,
    ) {}
}
