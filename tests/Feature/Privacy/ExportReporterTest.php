<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Actions\ExportReporterAction;
use RefactorCircus\Heckler\Domains\Report\Data\ReporterData;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterExportedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterExportingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/*
 * Exporting a reporter's data (criterion 73, GDPR Art. 15 and 20): their
 * reports with the fields they see, and their attachments' metadata.
 */

it('exports every report of the user with the sender\'s fields and attachment metadata', function (): void {
    Event::fake([ReporterExportingActionEvent::class, ReporterExportedActionEvent::class]);
    $ada = user();
    $older = ReportModel::factory()->filed()->by($ada)->create(['submitted_at' => now()->subDay(), 'reasoning' => 'Triage reasoning.']);
    $newer = ReportModel::factory()->by($ada)->create(['message' => 'Dark mode please, the screen is too bright.']);
    $attachment = AttachmentModel::factory()->clean()->create(['report_id' => $older->id, 'name' => 'screenshot.png']);
    $stranger = ReportModel::factory()->by(user('Grace Hopper'))->create();
    $morph = ReportModel::morphOf($ada);

    $document = app(ExportReporterAction::class)->execute(new ReporterData($morph['type'], $morph['id']));

    expect($document['reporter'])->toBe($morph)
        ->and($document['exported_at'])->toBeString()
        ->and(array_column($document['reports'], 'reference'))->toBe([$older->reference, $newer->reference])
        ->and(array_keys($document['reports'][0]))->toBe(['reference', 'type', 'message', 'page', 'public_status', 'public_note', 'submitted_at', 'contact_consent', 'attachments'])
        ->and($document['reports'][1]['message'])->toBe('Dark mode please, the screen is too bright.')
        ->and($document['reports'][0]['attachments'])->toBe([[
            'id' => $attachment->id,
            'name' => 'screenshot.png',
            'mime' => $attachment->mime,
            'size' => $attachment->size,
            'scan_status' => 'clean',
        ]]);

    $json = (string) json_encode($document);
    foreach ([$stranger->reference, (string) $older->issue_key, 'Triage reasoning.', $attachment->path, $older->idempotency_key] as $hidden) {
        expect($json)->not->toContain($hidden);
    }

    Event::assertDispatched(ReporterExportingActionEvent::class, fn (ReporterExportingActionEvent $event): bool => $event->userType === $morph['type'] && $event->userId === $morph['id']);
    Event::assertDispatched(ReporterExportedActionEvent::class, fn (ReporterExportedActionEvent $event): bool => $event->reports === 2 && $event->attachments === 1);
});

it('exports an empty list for a user with no reports', function (): void {
    $document = app(ExportReporterAction::class)->execute(new ReporterData('users', '404'));

    expect($document['reports'])->toBe([]);
});
