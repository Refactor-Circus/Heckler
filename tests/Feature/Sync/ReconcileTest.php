<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\Heckler\Domains\Report\Actions\ListStaleIssueKeysAction;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRequestFailedException;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * The reconcile, `heckler:sync` (criteria 67, 89): stale filed reports,
 * one read per issue, at most max_per_run, stopping on a rate limit, with
 * or without webhooks.
 */

beforeEach(function (): void {
    $this->tracker = Heckler::fakeTracker(name: 'jira');
});

function staleReport(string $issueKey, int $minutesAgo = 600, array $attributes = []): ReportModel
{
    return ReportModel::factory()->filed()->create([
        'tracker' => 'jira',
        'issue_key' => $issueKey,
        'synced_at' => Carbon::now()->subMinutes($minutesAgo),
        ...$attributes,
    ]);
}

it('re-reads each stale issue once, least recently synced first, and brings its reports in step', function (): void {
    $this->tracker->seed('FB-1', IssueStateCategory::Done);
    $this->tracker->seed('FB-2', IssueStateCategory::Started);
    $this->tracker->seed('FB-3', IssueStateCategory::Done);
    $first = staleReport('FB-1', 700);
    $duplicate = staleReport('FB-1', 400);
    $second = staleReport('FB-2', 900);
    $fresh = staleReport('FB-3', 30);

    $this->artisan('heckler:sync')->assertSuccessful();

    expect($this->tracker->finds())->toBe(['FB-2', 'FB-1'])
        ->and($first->fresh()->status)->toBe(ReportStatus::Resolved)
        ->and($duplicate->fresh()->status)->toBe(ReportStatus::Resolved)
        ->and($second->fresh())->status->toBe(ReportStatus::Filed)->issue_state->toBe(IssueStateCategory::Started)
        ->and($fresh->fresh())->status->toBe(ReportStatus::Filed)->issue_state->toBe(IssueStateCategory::Unstarted);
});

it('honours max_per_run', function (): void {
    config(['heckler.sync.reconcile.max_per_run' => 2]);

    foreach (['FB-1', 'FB-2', 'FB-3'] as $index => $key) {
        $this->tracker->seed($key, IssueStateCategory::Started);
        staleReport($key, 1000 - $index);
    }

    $this->artisan('heckler:sync')->assertSuccessful();

    expect($this->tracker->finds())->toBe(['FB-1', 'FB-2']);
});

it('honours stale_after_minutes', function (): void {
    config(['heckler.sync.reconcile.stale_after_minutes' => 60]);
    $this->tracker->seed('FB-1', IssueStateCategory::Started);
    $this->tracker->seed('FB-2', IssueStateCategory::Started);
    staleReport('FB-1', 90);
    staleReport('FB-2', 30);

    $this->artisan('heckler:sync')->assertSuccessful();

    expect($this->tracker->finds())->toBe(['FB-1']);
});

it('stops at the first rate limit and leaves the rest for the next run', function (): void {
    $this->tracker->seed('FB-1', IssueStateCategory::Done);
    $this->tracker->seed('FB-2', IssueStateCategory::Done);
    $first = staleReport('FB-1', 900);
    $second = staleReport('FB-2', 800);
    $this->tracker->rateLimitNext(120);

    $this->artisan('heckler:sync')->assertFailed();

    expect($this->tracker->finds())->toBe([])
        ->and($first->fresh()->status)->toBe(ReportStatus::Filed)
        ->and($second->fresh()->status)->toBe(ReportStatus::Filed);
});

it('carries on past an issue it cannot read, so one broken issue never blocks the rest', function (): void {
    $this->tracker->seed('FB-2', IssueStateCategory::Done);
    staleReport('FB-1', 900);
    $second = staleReport('FB-2', 800);
    $this->tracker->failNext(TrackerRequestFailedException::forStatus('jira', 'find issue', 500));

    $this->artisan('heckler:sync')->assertFailed();

    expect($this->tracker->finds())->toBe(['FB-2'])
        ->and($second->fresh()->status)->toBe(ReportStatus::Resolved);
});

it('runs without webhooks, in poll-only mode', function (): void {
    config(['heckler.sync.webhooks.enabled' => false, 'heckler.impex.enabled' => false]);
    $this->tracker->seed('FB-1', IssueStateCategory::Done);
    $report = staleReport('FB-1');

    $this->artisan('heckler:sync')->assertSuccessful();

    expect($report->fresh()->status)->toBe(ReportStatus::Resolved);
});

it('lists only filed reports on the current tracker', function (): void {
    staleReport('FB-1', attributes: ['tracker' => 'other']);
    ReportModel::factory()->resolved()->create(['tracker' => 'jira', 'issue_key' => 'FB-2', 'synced_at' => Carbon::now()->subDay()]);
    ReportModel::factory()->create(['tracker' => null, 'issue_key' => null]);
    staleReport('FB-3', attributes: ['synced_at' => null]);

    expect(app(ListStaleIssueKeysAction::class)->execute('jira', 360, 200))->toBe(['FB-3']);
});

it('syncs one issue now with --issue, stale or not', function (): void {
    $this->tracker->seed('FB-1', IssueStateCategory::Done);
    $report = staleReport('FB-1', 5);

    $this->artisan('heckler:sync', ['--issue' => 'FB-1'])->assertSuccessful();

    expect($this->tracker->finds())->toBe(['FB-1'])
        ->and($report->fresh()->status)->toBe(ReportStatus::Resolved);
});

it('does nothing while the reconcile is off', function (): void {
    config(['heckler.sync.reconcile.enabled' => false]);
    staleReport('FB-1');

    $this->artisan('heckler:sync')->assertSuccessful();

    expect($this->tracker->finds())->toBe([]);
});
