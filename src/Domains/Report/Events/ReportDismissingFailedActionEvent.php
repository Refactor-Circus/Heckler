<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `DismissReportAction` threw after it announced
 * `ReportDismissingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class ReportDismissingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $reportId,
        public string $reference,
        public ?string $reason,
    ) {}
}
