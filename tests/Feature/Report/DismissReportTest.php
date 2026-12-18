<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Report\Actions\DismissReportAction;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportDismissedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportDismissingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/*
 * Dismissing a report (criterion 22).
 */

function dismissReport(ReportModel $report, ?string $reason = null, ?string $publicNote = null): ReportModel
{
    return app(DismissReportAction::class)->execute($report, $reason, $publicNote);
}

it('closes an unfiled report with the admin\'s public note', function (): void {
    Event::fake([ReportDismissingActionEvent::class, ReportDismissedActionEvent::class]);
    $report = ReportModel::factory()->awaitingReview()->create();

    dismissReport($report, 'Out of scope for the product.', '  Thanks — this is not something we plan to build.  ');

    expect($report->fresh())
        ->status->toBe(ReportStatus::Dismissed)
        ->public_status->toBe(PublicStatus::Closed)
        ->public_note->toBe('Thanks — this is not something we plan to build.');

    Event::assertDispatched(ReportDismissingActionEvent::class, fn (ReportDismissingActionEvent $event): bool => $event->reason === 'Out of scope for the product.');
    Event::assertDispatched(ReportDismissedActionEvent::class, fn (ReportDismissedActionEvent $event): bool => $event->reportId === $report->id
        && $event->from === PublicStatus::UnderReview
        && $event->to === PublicStatus::Closed
        && $event->hasPublicNote
        && ! str_contains((string) json_encode(get_object_vars($event)), 'plan to build'));
});

it('dismisses from every unfiled status at rest', function (ReportStatus $status): void {
    $report = ReportModel::factory()->create(['status' => $status]);

    expect(dismissReport($report)->status)->toBe(ReportStatus::Dismissed)
        ->and($report->public_note)->toBeNull();
})->with([ReportStatus::Received, ReportStatus::AwaitingReview, ReportStatus::Flagged, ReportStatus::Deferred, ReportStatus::Failed]);

it('refuses a filed report: its issue is closed instead', function (ReportStatus $status): void {
    $report = ReportModel::factory()->filed()->create(['status' => $status]);

    try {
        dismissReport($report);
        $this->fail('The filed report was dismissed.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['report' => ['A filed report cannot be dismissed; close its issue instead.']]);
    }
})->with([ReportStatus::Filed, ReportStatus::Resolved]);

it('refuses a report a job holds, and one already dismissed', function (ReportStatus $status, string $message): void {
    $report = ReportModel::factory()->create(['status' => $status]);

    expect(fn (): ReportModel => dismissReport($report))->toThrow(ValidationException::class, $message);
})->with([
    [ReportStatus::Triaging, 'The report is being processed.'],
    [ReportStatus::Filing, 'The report is being processed.'],
    [ReportStatus::Dismissed, 'The report is already dismissed.'],
]);

it('refuses an over-long public note or reason', function (?string $reason, ?string $note, string $field): void {
    $report = ReportModel::factory()->create();

    try {
        dismissReport($report, $reason, $note);
        $this->fail('Nothing was refused.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toBe([$field])
            ->and($report->fresh()?->status)->toBe(ReportStatus::Received);
    }
})->with([
    [null, str_repeat('n', 501), 'public_note'],
    [str_repeat('r', 256), null, 'reason'],
]);

it('redacts the public note at rest when redaction.at_rest is on', function (): void {
    config(['heckler.redaction.at_rest' => true]);
    $report = ReportModel::factory()->create();

    dismissReport($report, null, 'Write to ada@example.com for more.');

    expect($report->fresh()?->public_note)->toBe('Write to [redacted:email] for more.');
});
