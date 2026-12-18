<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * The issue keys due a re-read were listed.
 */
final class StaleIssueKeysListedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  list<string>  $issueKeys
     */
    public function __construct(
        public string $tracker,
        public array $issueKeys,
    ) {}
}
