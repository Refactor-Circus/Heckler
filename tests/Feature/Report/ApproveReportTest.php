<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Report\Actions\ApproveReportAction;
use RefactorCircus\Heckler\Domains\Report\Data\ApproveReportData;
use RefactorCircus\Heckler\Domains\Report\Enums\Priority;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportApprovedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportApprovingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * Approving a report for filing (criterion 18): the reviewer's overrides,
 * the status guard, filing allowed, and the hand-over to the filing job.
 */

beforeEach(function (): void {
    config(['heckler.filing.enabled' => true]);
    Heckler::fakeTracker();
    $this->pipeline = fakePipeline();
});

/**
 * @param  array<string, mixed>  $input
 */
function approveReport(ReportModel $report, array $input = [], ?User $reviewer = null): ReportModel
{
    return app(ApproveReportAction::class)->execute($report, ApproveReportData::from($input), $reviewer ?? admin('Reviewer'));
}

it('moves the report to filing with the reviewer\'s overrides and queues filing', function (): void {
    Event::fake([ReportApprovingActionEvent::class, ReportApprovedActionEvent::class]);
    $reviewer = admin('Reviewer');
    $report = ReportModel::factory()->awaitingReview()->create();

    approveReport($report, [
        'type' => 'idea',
        'summary' => 'Export to CSV from the orders page',
        'priority' => 'high',
        'decision' => 'duplicate',
        'duplicate_of' => 'FAKE-12',
        'public_note' => 'Thanks, this is on our list.',
    ], $reviewer);

    expect($report->fresh())
        ->status->toBe(ReportStatus::Filing)
        ->public_status->toBe(PublicStatus::UnderReview)
        ->type->toBe('idea')
        ->suggested_type->toBe('bug')
        ->summary->toBe('Export to CSV from the orders page')
        ->priority->toBe(Priority::High)
        ->public_note->toBe('Thanks, this is on our list.')
        ->decision->toBe(['outcome' => 'duplicate', 'duplicate_of' => 'FAKE-12', 'related_to' => null, 'by' => 'review'])
        ->reviewed_by_type->toBe($reviewer->getMorphClass())
        ->reviewed_by_id->toBe((string) $reviewer->getKey())
        ->reviewed_at->not->toBeNull()
        ->and($this->pipeline->filing)->toBe([$report->reference])
        ->and($this->pipeline->triage)->toBe([]);

    Event::assertDispatched(ReportApprovingActionEvent::class, fn (ReportApprovingActionEvent $event): bool => $event->reportId === $report->id && $event->decision === 'duplicate');
    Event::assertDispatched(ReportApprovedActionEvent::class, fn (ReportApprovedActionEvent $event): bool => $event->reference === $report->reference);
});

it('keeps what triage decided when the reviewer overrides nothing', function (): void {
    $report = ReportModel::factory()->awaitingReview()->create([
        'decision' => ['outcome' => 'new', 'duplicate_of' => null, 'related_to' => 'FAKE-3', 'by' => 'triage'],
    ]);

    approveReport($report);

    expect($report->fresh())
        ->type->toBe('bug')
        ->priority->toBe(Priority::Normal)
        ->decision->toBe(['outcome' => 'new', 'duplicate_of' => null, 'related_to' => 'FAKE-3', 'by' => 'review']);
});

it('files as new with the related issue triage found when the reviewer says new', function (): void {
    $report = ReportModel::factory()->flagged()->create([
        'decision' => ['outcome' => 'duplicate', 'duplicate_of' => 'FAKE-1', 'related_to' => null, 'by' => 'triage'],
    ]);

    approveReport($report, ['decision' => 'new']);

    expect($report->fresh()?->decision)->toBe(['outcome' => 'new', 'duplicate_of' => null, 'related_to' => null, 'by' => 'review']);
});

it('approves from awaiting_review, flagged, deferred and failed', function (Closure $state): void {
    $report = $state(ReportModel::factory())->create();

    expect(approveReport($report)->status)->toBe(ReportStatus::Filing);
})->with([
    'awaiting_review' => fn ($f) => $f->awaitingReview(),
    'flagged' => fn ($f) => $f->flagged(),
    'deferred' => fn ($f) => $f->deferred(),
    'failed' => fn ($f) => $f->failed(),
]);

it('refuses any other status, keyed report', function (ReportStatus $status): void {
    $report = ReportModel::factory()->create(['status' => $status]);

    expect(fn (): ReportModel => approveReport($report))->toThrow(ValidationException::class, "A report that is {$status->value} cannot be approved.")
        ->and($this->pipeline->filing)->toBe([]);
})->with([ReportStatus::Received, ReportStatus::Triaging, ReportStatus::Filing, ReportStatus::Filed, ReportStatus::Resolved, ReportStatus::Dismissed]);

it('refuses while filing is not allowed', function (Closure $turnOff): void {
    $turnOff();
    $report = ReportModel::factory()->awaitingReview()->create();

    try {
        approveReport($report);
        $this->fail('Approval was not refused.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toBe(['report']);
    }

    expect($report->fresh()?->status)->toBe(ReportStatus::AwaitingReview)
        ->and($this->pipeline->filing)->toBe([]);
})->with([
    'filing.enabled off' => fn () => config(['heckler.filing.enabled' => false]),
    'the filing switch off' => fn () => Heckler::gateUsing(fn (string $switch): bool => $switch !== 'filing'),
    'heckler off' => fn () => config(['heckler.enabled' => false]),
    'the null tracker' => function (): void {
        app(TrackerManager::class)->swap(null);
        config(['heckler.tracker.driver' => 'null']);
    },
]);

it('needs a key for a duplicate, and none for new', function (array $input): void {
    expect(fn (): ApproveReportData => ApproveReportData::from($input))->toThrow(ValidationException::class);
})->with([
    'duplicate without a key' => [['decision' => 'duplicate']],
    'new with a key' => [['decision' => 'new', 'duplicate_of' => 'FAKE-1']],
    'unknown decision' => [['decision' => 'merge']],
    'unknown priority' => [['priority' => 'whenever']],
    'unknown type' => [['type' => 'rant']],
    'a key with spaces' => [['decision' => 'duplicate', 'duplicate_of' => 'FAKE 1']],
    'a long public note' => [['public_note' => str_repeat('n', 501)]],
]);

it('loses to a job that moved the report first', function (): void {
    $report = ReportModel::factory()->deferred()->create();
    ReportModel::query()->findOrFail($report->id)->claim(ReportStatus::Deferred, ReportStatus::Triaging);

    expect(fn (): ReportModel => approveReport($report))->toThrow(ValidationException::class, 'The report changed while you were reviewing it.')
        ->and($this->pipeline->filing)->toBe([]);
});
