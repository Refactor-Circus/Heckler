<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * What a reporter is told about their report changed, because its issue
 * moved (criterion 66). It carries the reference and the two public
 * statuses only: never a tracker status name, comment or description
 * (criterion 69). The reporter is notified from here (criterion 77).
 */
final class ReportPublicStatusChangedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $reference,
        public PublicStatus $from,
        public PublicStatus $to,
    ) {}
}
