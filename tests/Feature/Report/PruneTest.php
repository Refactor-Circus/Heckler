<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/*
 * Pruning reports (criterion 10): resting reports past retention.days, any
 * report past twice that, and their attachments and files with them.
 */

beforeEach(function (): void {
    Storage::fake('local');
});

/**
 * A report of the given age and status, with one attachment on the disk.
 */
function reportAged(int $days, ReportStatus $status): ReportModel
{
    $report = ReportModel::factory()->create(['status' => $status, 'created_at' => Carbon::now()->subDays($days)]);
    $attachment = AttachmentModel::factory()->create(['report_id' => $report->id]);
    Storage::disk('local')->put($attachment->path, 'bytes');

    return $report;
}

/**
 * @return list<string>
 */
function survivingReports(): array
{
    return ReportModel::query()->orderBy('id')->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
}

function pruneReports(): void
{
    test()->artisan('model:prune', ['--model' => [ReportModel::class]])->assertSuccessful();
}

it('prunes resting reports past retention.days and any report past twice that', function (): void {
    config(['heckler.retention.days' => 180]);

    $keptYoung = reportAged(10, ReportStatus::Filed);
    $prunedDismissed = reportAged(181, ReportStatus::Dismissed);
    $prunedResolved = reportAged(200, ReportStatus::Resolved);
    $prunedFiled = reportAged(190, ReportStatus::Filed);
    $keptWaiting = reportAged(300, ReportStatus::AwaitingReview);
    $prunedAncient = reportAged(361, ReportStatus::Deferred);

    pruneReports();

    expect(survivingReports())->toEqualCanonicalizing([$keptYoung->id, $keptWaiting->id])
        ->and(AttachmentModel::query()->pluck('report_id')->all())->toEqualCanonicalizing([$keptYoung->id, $keptWaiting->id])
        ->and(Storage::disk('local')->allFiles())->toHaveCount(2);

    foreach ([$prunedDismissed, $prunedResolved, $prunedFiled, $prunedAncient] as $report) {
        expect(ReportModel::query()->find($report->id))->toBeNull();
    }
});

it('prunes the resting reports at once with 0, and nothing else', function (): void {
    config(['heckler.retention.days' => 0]);

    $resting = reportAged(0, ReportStatus::Resolved);
    $waiting = reportAged(400, ReportStatus::Failed);

    pruneReports();

    expect(survivingReports())->toBe([$waiting->id])
        ->and(ReportModel::query()->find($resting->id))->toBeNull()
        ->and(AttachmentModel::query()->where('report_id', $resting->id)->exists())->toBeFalse();
});

it('keeps everything with null', function (): void {
    config(['heckler.retention.days' => null, 'heckler.retention.attachment_days' => null]);

    reportAged(1000, ReportStatus::Dismissed);
    reportAged(1000, ReportStatus::Received);

    pruneReports();

    expect(survivingReports())->toHaveCount(2)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(2);
});

it('prunes in chunks', function (): void {
    config(['heckler.retention.days' => 1]);

    foreach (range(1, 5) as $i) {
        reportAged(10, ReportStatus::Dismissed);
    }

    expect((new ReportModel)->pruneAll(2))->toBe(5)
        ->and(survivingReports())->toBe([])
        ->and(AttachmentModel::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});
