<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Report\Actions\RetryReportAction;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportRetriedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportRetryingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/*
 * Retrying a report (criterion 23): deferred and failed reports, and stale
 * ones a job lost hold of.
 */

beforeEach(function (): void {
    $this->pipeline = fakePipeline();
});

function retryReport(ReportModel $report): ReportModel
{
    return app(RetryReportAction::class)->execute($report);
}

it('sends a triaged deferred report back to filing', function (): void {
    Event::fake([ReportRetryingActionEvent::class, ReportRetriedActionEvent::class]);
    $report = ReportModel::factory()->deferred()->create(['last_error' => 'cap']);

    retryReport($report);

    expect($report->fresh())->status->toBe(ReportStatus::Filing)->last_error->toBeNull()
        ->and($this->pipeline->filing)->toBe([$report->reference])
        ->and($this->pipeline->triage)->toBe([]);

    Event::assertDispatched(ReportRetryingActionEvent::class, fn (ReportRetryingActionEvent $event): bool => $event->reportId === $report->id);
    Event::assertDispatched(ReportRetriedActionEvent::class, fn (ReportRetriedActionEvent $event): bool => $event->stage === 'filing');
});

it('sends a report that failed before triage back to triage, where the job claims it', function (): void {
    $report = ReportModel::factory()->failed()->create();

    retryReport($report);

    expect($report->fresh()?->status)->toBe(ReportStatus::Failed)
        ->and($this->pipeline->triage)->toBe([$report->reference])
        ->and($this->pipeline->filing)->toBe([]);
});

it('sends a report that failed while filing back to filing', function (): void {
    $report = ReportModel::factory()->failed()->create(['triaged_at' => Carbon::now()]);

    retryReport($report);

    expect($report->fresh()?->status)->toBe(ReportStatus::Filing)
        ->and($this->pipeline->filing)->toBe([$report->reference]);
});

it('releases a stale triaging report to received and triages it again', function (): void {
    config(['heckler.pipeline.stale_after_minutes' => 15]);
    $report = ReportModel::factory()->create(['status' => ReportStatus::Triaging, 'updated_at' => Carbon::now()->subMinutes(16)]);

    retryReport($report);

    expect($report->fresh()?->status)->toBe(ReportStatus::Received)
        ->and($this->pipeline->triage)->toBe([$report->reference]);
});

it('queues a stale filing report again as it is', function (): void {
    $report = ReportModel::factory()->awaitingReview()->create();
    $report->claim(ReportStatus::AwaitingReview, ReportStatus::Filing);
    ReportModel::query()->whereKey($report->id)->toBase()->update(['updated_at' => Carbon::now()->subMinutes(30)]);

    retryReport($report->fresh());

    expect($report->fresh()?->status)->toBe(ReportStatus::Filing)
        ->and($this->pipeline->filing)->toBe([$report->reference]);
});

it('refuses a report a job is still working on', function (ReportStatus $status): void {
    $report = ReportModel::factory()->create(['status' => $status, 'updated_at' => Carbon::now()->subMinutes(5)]);

    expect(fn (): ReportModel => retryReport($report))->toThrow(ValidationException::class, 'The report is still being processed.')
        ->and($this->pipeline->triage)->toBe([])
        ->and($this->pipeline->filing)->toBe([]);
})->with([ReportStatus::Triaging, ReportStatus::Filing]);

it('refuses any other status, keyed report', function (ReportStatus $status): void {
    $report = ReportModel::factory()->create(['status' => $status]);

    try {
        retryReport($report);
        $this->fail('The retry was not refused.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['report' => ["A report that is {$status->value} cannot be retried."]]);
    }
})->with([ReportStatus::Received, ReportStatus::AwaitingReview, ReportStatus::Flagged, ReportStatus::Filed, ReportStatus::Resolved, ReportStatus::Dismissed]);
