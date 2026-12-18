<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/*
 * `heckler:prune` (criteria 10, 73, 89): model pruning for both models.
 */

it('prunes reports past retention with their files, and attachments past attachment_days', function (): void {
    Storage::fake('local');
    $old = ReportModel::factory()->create(['status' => ReportStatus::Dismissed, 'created_at' => Carbon::now()->subDays(181)]);
    $oldFile = AttachmentModel::factory()->create(['report_id' => $old->id]);
    $kept = ReportModel::factory()->create(['status' => ReportStatus::Filed]);
    $staleFile = AttachmentModel::factory()->create(['report_id' => $kept->id, 'created_at' => Carbon::now()->subDays(31)]);
    $freshFile = AttachmentModel::factory()->create(['report_id' => $kept->id]);

    foreach ([$oldFile, $staleFile, $freshFile] as $attachment) {
        Storage::disk('local')->put($attachment->path, 'bytes');
    }

    $this->artisan('heckler:prune')->assertSuccessful();

    expect(ReportModel::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(AttachmentModel::query()->pluck('id')->all())->toBe([$freshFile->id]);
    Storage::disk('local')->assertMissing([$oldFile->path, $staleFile->path]);
    Storage::disk('local')->assertExists($freshFile->path);
});

it('keeps everything with retention off', function (): void {
    config(['heckler.retention.days' => null, 'heckler.retention.attachment_days' => null]);
    $report = ReportModel::factory()->create(['status' => ReportStatus::Dismissed, 'created_at' => Carbon::now()->subYears(3)]);

    $this->artisan('heckler:prune')->assertSuccessful();

    expect($report->fresh())->not->toBeNull();
});
