<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Sync\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `SyncIssueAction` threw after it announced `IssueSyncingActionEvent`.
 * Carries what that event does, plus the exception, which still reaches the
 * caller.
 */
final class IssueSyncingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $tracker,
        public string $issueKey,
    ) {}
}
