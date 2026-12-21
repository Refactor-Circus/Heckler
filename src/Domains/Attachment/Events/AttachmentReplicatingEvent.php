<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The AttachmentModel `replicating` Eloquent event.
 */
final class AttachmentReplicatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public AttachmentModel $attachment) {}

    public function model(): Model
    {
        return $this->attachment;
    }

    public function hook(): string
    {
        return 'replicating';
    }
}
