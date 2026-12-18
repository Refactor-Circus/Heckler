<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A reporter's reports and files were deleted (criterion 73, decision
 * Q-7). It carries the morph, the counts, the issue keys whose tracker
 * copy is queued for redaction and those left for the host (no
 * `RedactsContent` capability, filing off, or a duplicate without a
 * comment id); never report text.
 */
final class ReporterForgottenActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  list<string>  $redactionQueued  the issue keys whose copy is queued for redaction
     * @param  list<string>  $leftForHost  the issue keys the host must clean up itself
     */
    public function __construct(
        public string $userType,
        public string $userId,
        public int $reports,
        public int $attachments,
        public array $redactionQueued,
        public array $leftForHost,
    ) {}
}
