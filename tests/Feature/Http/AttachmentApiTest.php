<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/*
 * Downloading attachments (criterion 31) and sending them (criteria 13, 26).
 */

beforeEach(function (): void {
    Storage::fake('local');
    fakePipeline();
});

/**
 * A stored attachment of the report, its file on the fake disk.
 */
function downloadableAttachment(ReportModel $report, ScanStatus $status = ScanStatus::Clean): AttachmentModel
{
    $attachment = AttachmentModel::factory()->create([
        'report_id' => $report->id,
        'name' => 'checkout.png',
        'mime' => 'image/png',
        'scan_status' => $status,
    ]);

    Storage::disk('local')->put($attachment->path, testImage());

    return $attachment;
}

function attachmentUrl(AttachmentModel $attachment): string
{
    return route('heckler.attachments.show', ['report' => $attachment->report?->reference, 'attachment' => $attachment->id]);
}

it('serves the sender\'s clean file as a download that is never sniffed or kept', function (): void {
    $owner = member();
    $attachment = downloadableAttachment(ReportModel::factory()->by($owner)->create());

    $response = $this->actingAs($owner)->get(attachmentUrl($attachment))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment;')->toContain('checkout.png')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($response->streamedContent())->toBe(testImage());
});

it('serves a pending or unscanned file to view-any only', function (ScanStatus $status): void {
    $owner = member();
    $attachment = downloadableAttachment(ReportModel::factory()->by($owner)->create(), $status);

    $this->actingAs($owner)->get(attachmentUrl($attachment))->assertForbidden();
    $this->actingAs(admin('Admin'))->get(attachmentUrl($attachment))->assertOk();
})->with([ScanStatus::Pending, ScanStatus::Unscanned, ScanStatus::Error]);

it('never serves an infected file, not even to view-any', function (): void {
    $owner = member();
    $attachment = downloadableAttachment(ReportModel::factory()->by($owner)->create(), ScanStatus::Infected);

    $this->actingAs($owner)->get(attachmentUrl($attachment))->assertForbidden();
    $this->actingAs(admin('Admin'))->get(attachmentUrl($attachment))->assertForbidden();
});

it('answers 404 to a stranger, and for a file of another report', function (): void {
    $owner = member();
    $attachment = downloadableAttachment(ReportModel::factory()->by($owner)->create());
    $other = ReportModel::factory()->by($owner)->create();

    $this->actingAs(member('Stranger'))->get(attachmentUrl($attachment))->assertNotFound();
    $this->actingAs($owner)->get(route('heckler.attachments.show', ['report' => $other->reference, 'attachment' => $attachment->id]))->assertNotFound();
});

it('refuses a guest with 401', function (): void {
    $attachment = downloadableAttachment(ReportModel::factory()->create());

    $this->getJson(attachmentUrl($attachment))->assertUnauthorized();
});

it('takes attachments as multipart while they are on, listing their names to the sender', function (): void {
    config(['heckler.attachments.enabled' => true]);
    $owner = member();

    $response = $this->actingAs($owner)->post(route('heckler.reports.store'), [
        'message' => 'The checkout page shows a blank total.',
        'attachments' => [UploadedFile::fake()->createWithContent('checkout.png', testImage())],
    ], ['Accept' => 'application/json'])->assertCreated();

    expect($response->json('data.attachments.0.name'))->toBe('checkout.png')
        ->and($response->json('data.attachments.0'))->not->toHaveKeys(['path', 'disk', 'sha256']);
});

it('refuses a renamed HTML file', function (): void {
    config(['heckler.attachments.enabled' => true]);

    $this->actingAs(member())->post(route('heckler.reports.store'), [
        'message' => 'The checkout page shows a blank total.',
        'attachments' => [UploadedFile::fake()->createWithContent('checkout.png', '<html><script>alert(1)</script></html>')],
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    expect(ReportModel::query()->count())->toBe(0);
});
