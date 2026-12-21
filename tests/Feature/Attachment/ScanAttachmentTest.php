<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\Heckler\Domains\Attachment\Actions\ScanAttachmentAction;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Events\AttachmentScannedActionEvent;
use RefactorCircus\Heckler\Domains\Attachment\Events\AttachmentScanningActionEvent;
use RefactorCircus\Heckler\Domains\Attachment\Jobs\ScanAttachmentJob;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Attachment\Values\ScanResult;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * The host's scanner hook (criterion 74): clean, infected, error, and
 * unscanned with no scanner.
 */

function scanAttachment(AttachmentModel $attachment): AttachmentModel
{
    return app(ScanAttachmentAction::class)->execute($attachment);
}

it('records unscanned with no scanner', function (): void {
    $attachment = scanAttachment(AttachmentModel::factory()->create());

    expect($attachment->fresh()?->scan_status)->toBe(ScanStatus::Unscanned)
        ->and($attachment->fresh()?->scanned_at)->not->toBeNull();
});

it('records what the scanner found', function (Closure $result, ScanStatus $status): void {
    $seen = null;
    Heckler::scanAttachmentsUsing(function (AttachmentModel $attachment) use (&$seen, $result): mixed {
        $seen = $attachment->id;

        return $result();
    });
    $attachment = AttachmentModel::factory()->create();

    scanAttachment($attachment);

    expect($seen)->toBe($attachment->id)
        ->and($attachment->fresh()?->scan_status)->toBe($status)
        ->and($attachment->fresh()?->scanned_at)->not->toBeNull();
})->with([
    'clean' => [fn (): ScanResult => ScanResult::clean(), ScanStatus::Clean],
    'infected' => [fn (): ScanResult => ScanResult::infected(), ScanStatus::Infected],
    'an error' => [fn (): ScanResult => ScanResult::error(), ScanStatus::Error],
    'not a ScanResult' => [fn (): string => 'clean', ScanStatus::Error],
]);

it('records an error when the scanner throws', function (): void {
    Heckler::scanAttachmentsUsing(fn (): never => throw new RuntimeException('clamd is down'));

    expect(scanAttachment(AttachmentModel::factory()->create())->scan_status)->toBe(ScanStatus::Error);
});

it('refuses a scan result that is not a verdict', function (ScanStatus $status): void {
    new ScanResult($status);
})->with([ScanStatus::Pending, ScanStatus::Unscanned])->throws(InvalidArgumentException::class);

it('dispatches its event pair with the ids and status only', function (): void {
    Event::fake([AttachmentScanningActionEvent::class, AttachmentScannedActionEvent::class]);
    Heckler::scanAttachmentsUsing(fn (): ScanResult => ScanResult::infected());
    $attachment = AttachmentModel::factory()->create(['name' => 'secret-plans.png']);

    scanAttachment($attachment);

    Event::assertDispatched(AttachmentScanningActionEvent::class, fn (AttachmentScanningActionEvent $event): bool => $event->attachmentId === $attachment->id && $event->reportId === $attachment->report_id);
    Event::assertDispatched(AttachmentScannedActionEvent::class, fn (AttachmentScannedActionEvent $event): bool => $event->attachmentId === $attachment->id
        && $event->status === ScanStatus::Infected
        && ! str_contains(serialize($event), 'secret-plans'));
});

it('scans a pending attachment from the queue', function (): void {
    Heckler::scanAttachmentsUsing(fn (): ScanResult => ScanResult::clean());
    $attachment = AttachmentModel::factory()->create();

    ScanAttachmentJob::dispatchSync($attachment->id);

    expect($attachment->fresh()?->scan_status)->toBe(ScanStatus::Clean);
});

it('leaves an attachment already scanned, or gone, alone', function (): void {
    Heckler::scanAttachmentsUsing(fn (): ScanResult => ScanResult::clean());
    $infected = AttachmentModel::factory()->infected()->create();

    ScanAttachmentJob::dispatchSync($infected->id);
    ScanAttachmentJob::dispatchSync('01jfz00000000000000000gone');

    expect($infected->fresh()?->scan_status)->toBe(ScanStatus::Infected);
});

it('runs on the pipeline queue', function (): void {
    config(['heckler.pipeline.connection' => 'redis', 'heckler.pipeline.queue' => 'feedback', 'heckler.pipeline.tries' => 5]);

    $job = new ScanAttachmentJob('01jfz0000000000000000000aa');

    expect($job->connection)->toBe('redis')
        ->and($job->queue)->toBe('feedback')
        ->and($job->tries)->toBe(5);
});

it('tells which statuses may be forwarded to the tracker', function (): void {
    expect(ScanStatus::Clean->isForwardable(true))->toBeTrue()
        ->and(ScanStatus::Unscanned->isForwardable(true))->toBeFalse()
        ->and(ScanStatus::Unscanned->isForwardable(false))->toBeTrue()
        ->and(ScanStatus::Infected->isForwardable(false))->toBeFalse()
        ->and(ScanStatus::Pending->isForwardable(false))->toBeFalse()
        ->and(ScanStatus::Pending->isSettled())->toBeFalse()
        ->and(ScanStatus::Error->isSettled())->toBeTrue();
});
