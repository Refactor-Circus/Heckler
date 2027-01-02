<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `TriageReportAction` threw after it announced `ReportTriagingActionEvent`.
 * Carries what that event does, plus the exception, which still reaches the
 * caller.
 */
final class ReportTriagingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ?string $reference,
        public string $type,
    ) {}
}
