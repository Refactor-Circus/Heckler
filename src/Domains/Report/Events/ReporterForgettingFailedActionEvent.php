<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ForgetReporterAction` threw after it announced
 * `ReporterForgettingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class ReporterForgettingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $userType,
        public string $userId,
    ) {}
}
