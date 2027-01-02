<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `FileReportAction` threw after it announced `ReportFilingActionEvent`.
 * Carries what that event does, plus the exception, which still reaches the
 * caller.
 */
final class ReportFilingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $reportId,
        public string $reference,
        public string $decision,
        public ?string $duplicateOf,
    ) {}
}
