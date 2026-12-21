<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/*
 * `heckler:retry {reference?} {--deferred} {--failed} {--stale}`
 * (criterion 89), through RetryReportAction.
 */

beforeEach(function (): void {
    $this->pipeline = fakePipeline();
});

/**
 * One report in each retryable state, one stale, and one that is not.
 *
 * @return array{deferred: ReportModel, failed: ReportModel, stale: ReportModel, busy: ReportModel, received: ReportModel}
 */
function retryableReports(): array
{
    $stale = ReportModel::factory()->create(['status' => ReportStatus::Triaging]);
    ReportModel::query()->whereKey($stale->id)->toBase()->update(['updated_at' => Carbon::now()->subHour()]);

    return [
        'deferred' => ReportModel::factory()->deferred()->create(),
        'failed' => ReportModel::factory()->failed()->create(),
        'stale' => $stale->fresh() ?? $stale,
        'busy' => ReportModel::factory()->create(['status' => ReportStatus::Triaging]),
        'received' => ReportModel::factory()->create(),
    ];
}

it('retries one report by its reference', function (): void {
    $reports = retryableReports();

    $this->artisan('heckler:retry', ['reference' => $reports['deferred']->reference])
        ->expectsOutputToContain('Retried 1 report(s).')
        ->assertSuccessful();

    expect($this->pipeline->filing)->toBe([$reports['deferred']->reference])
        ->and($reports['deferred']->fresh()->status)->toBe(ReportStatus::Filing);
});

it('picks reports by flag, and the flags combine', function (array $flags, array $expected): void {
    $reports = retryableReports();

    $this->artisan('heckler:retry', $flags)->assertSuccessful();

    $retried = [...$this->pipeline->triage, ...$this->pipeline->filing];
    sort($retried);
    $wanted = array_map(fn (string $name): string => $reports[$name]->reference, $expected);
    sort($wanted);

    expect($retried)->toBe($wanted);
})->with([
    'deferred' => [['--deferred' => true], ['deferred']],
    'failed' => [['--failed' => true], ['failed']],
    'stale' => [['--stale' => true], ['stale']],
    'all three' => [['--deferred' => true, '--failed' => true, '--stale' => true], ['deferred', 'failed', 'stale']],
]);

it('reports a report the action refuses and fails', function (): void {
    $reports = retryableReports();

    $this->artisan('heckler:retry', ['reference' => $reports['received']->reference])
        ->expectsOutputToContain('cannot be retried')
        ->assertFailed();

    expect($this->pipeline->triage)->toBe([])->and($this->pipeline->filing)->toBe([]);
});

it('fails on an unknown reference', function (): void {
    $this->artisan('heckler:retry', ['reference' => 'FR-NOPE'])
        ->expectsOutputToContain('No report has the reference FR-NOPE.')
        ->assertFailed();
});

it('asks for a reference or a flag', function (): void {
    $this->artisan('heckler:retry')->assertExitCode(2);
});
