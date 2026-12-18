<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;

/**
 * A reporter is about to be forgotten (criterion 73, GDPR Art. 17). It
 * carries the reporter's morph only.
 */
final class ReporterForgettingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $userType,
        public string $userId,
    ) {}
}
