<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A report's files were stored, once the transaction committed. It carries
 * the ids of the new attachments, never their names.
 */
final class AttachmentsStoredActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  list<string>  $attachmentIds
     */
    public function __construct(
        public string $reportId,
        public array $attachmentIds,
    ) {}
}
