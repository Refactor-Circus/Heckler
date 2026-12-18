<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RefactorCircus\Heckler\Domains\Attachment\Actions\ScanAttachmentAction;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;

/**
 * Scan one stored attachment, on the pipeline's queue. The payload is the
 * attachment's id only. A file already scanned, or gone, is left alone.
 */
final class ScanAttachmentJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries;

    public function __construct(public string $attachmentId)
    {
        $config = app(Repository::class);
        $connection = $config->get('heckler.pipeline.connection');
        $queue = $config->get('heckler.pipeline.queue');
        $tries = $config->get('heckler.pipeline.tries', 3);

        $this->onConnection(is_string($connection) && $connection !== '' ? $connection : null);
        $this->onQueue(is_string($queue) && $queue !== '' ? $queue : null);
        $this->tries = is_numeric($tries) && (int) $tries > 0 ? (int) $tries : 3;
    }

    public function handle(ScanAttachmentAction $action): void
    {
        $attachment = AttachmentModel::query()->find($this->attachmentId);

        if (! $attachment instanceof AttachmentModel || $attachment->scan_status !== ScanStatus::Pending) {
            return;
        }

        $action->execute($attachment);
    }
}
