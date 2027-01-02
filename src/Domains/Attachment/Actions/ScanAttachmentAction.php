<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Actions;

use Illuminate\Support\Carbon;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Events\AttachmentScannedActionEvent;
use RefactorCircus\Heckler\Domains\Attachment\Events\AttachmentScanningActionEvent;
use RefactorCircus\Heckler\Domains\Attachment\Events\AttachmentScanningFailedActionEvent;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Attachment\Values\ScanResult;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Run the host's scanner (Heckler::scanAttachmentsUsing()) over one
 * attachment and record what it found, with the time. With no scanner the
 * file is `unscanned`. A scanner that throws, or answers with anything but
 * a ScanResult, records `error`, so a broken scanner never passes a file.
 */
final class ScanAttachmentAction extends Action
{
    public function __construct(private readonly Heckler $heckler) {}

    protected function handle(AttachmentModel $attachment): AttachmentModel
    {
        $announced = [$attachment->id, $attachment->report_id];

        AttachmentScanningActionEvent::dispatch(...$announced);

        try {
            $attachment = $this->perform($attachment);
        } catch (Throwable $exception) {
            AttachmentScanningFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        AttachmentScannedActionEvent::dispatch($attachment->id, $attachment->report_id, $attachment->scan_status);

        return $attachment;
    }

    private function perform(AttachmentModel $attachment): AttachmentModel
    {
        $status = $this->scan($attachment);

        Tables::db()->transaction(fn (): bool => $attachment->update([
            'scan_status' => $status,
            'scanned_at' => Carbon::now(),
        ]));

        return $attachment;
    }

    private function scan(AttachmentModel $attachment): ScanStatus
    {
        $scanner = $this->heckler->attachmentScanner();

        if ($scanner === null) {
            return ScanStatus::Unscanned;
        }

        try {
            $result = $scanner($attachment);
        } catch (Throwable) {
            // The exception may quote the file; only the status is kept.
            return ScanStatus::Error;
        }

        return $result instanceof ScanResult ? $result->status : ScanStatus::Error;
    }
}
