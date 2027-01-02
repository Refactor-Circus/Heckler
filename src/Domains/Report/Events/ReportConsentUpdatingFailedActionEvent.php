<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `UpdateContactConsentAction` threw after it announced
 * `ReportConsentUpdatingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class ReportConsentUpdatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $reportId,
        public string $reference,
        public bool $contactConsent,
    ) {}
}
