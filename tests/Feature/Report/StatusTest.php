<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Exceptions\InvalidStatusTransitionException;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\PublicStatusResolver;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;

/*
 * The pipeline status and its transitions (criterion 6), and the public
 * status derived from it (criterion 7).
 */

/**
 * The table of criterion 6, from => the statuses it may move to.
 *
 * @return array<string, list<string>>
 */
function allowedTransitions(): array
{
    return [
        'received' => ['triaging', 'dismissed'],
        'triaging' => ['awaiting_review', 'filing', 'flagged', 'deferred', 'failed', 'received', 'filed'],
        'awaiting_review' => ['filing', 'dismissed'],
        'flagged' => ['filing', 'dismissed'],
        'filing' => ['filed', 'failed', 'deferred', 'awaiting_review'],
        'deferred' => ['triaging', 'filing', 'dismissed'],
        'failed' => ['triaging', 'filing', 'dismissed'],
        'filed' => ['resolved'],
        'resolved' => ['filed'],
        'dismissed' => [],
    ];
}

dataset('every status pair', function (): array {
    $pairs = [];

    foreach (ReportStatus::cases() as $from) {
        foreach (ReportStatus::cases() as $to) {
            $allowed = in_array($to->value, allowedTransitions()[$from->value], true);
            $pairs["{$from->value} → {$to->value}"] = [$from, $to, $allowed];
        }
    }

    return $pairs;
});

it('allows exactly the moves of the transition table', function (ReportStatus $from, ReportStatus $to, bool $allowed): void {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with('every status pair');

it('makes dismissed the only terminal status', function (): void {
    expect(array_values(array_filter(ReportStatus::cases(), fn (ReportStatus $status): bool => $status->isTerminal())))
        ->toBe([ReportStatus::Dismissed]);
});

dataset('public status derivations', [
    'received' => [ReportStatus::Received, false, false, null, PublicStatus::Received],
    'triaging, never triaged' => [ReportStatus::Triaging, false, false, null, PublicStatus::Received],
    'triaging again, triaged before' => [ReportStatus::Triaging, true, false, null, PublicStatus::UnderReview],
    'awaiting review' => [ReportStatus::AwaitingReview, true, false, null, PublicStatus::UnderReview],
    'flagged' => [ReportStatus::Flagged, true, false, null, PublicStatus::UnderReview],
    'filing' => [ReportStatus::Filing, true, false, null, PublicStatus::UnderReview],
    'deferred after triage' => [ReportStatus::Deferred, true, false, null, PublicStatus::UnderReview],
    'failed before triage' => [ReportStatus::Failed, false, false, null, PublicStatus::Received],
    'dismissed' => [ReportStatus::Dismissed, true, false, null, PublicStatus::Closed],
    'filed, inbox only' => [ReportStatus::Filed, true, false, null, PublicStatus::Completed],
    'filed, issue in triage' => [ReportStatus::Filed, true, true, IssueStateCategory::Triage, PublicStatus::UnderReview],
    'filed, issue in backlog' => [ReportStatus::Filed, true, true, IssueStateCategory::Backlog, PublicStatus::Planned],
    'filed, issue unstarted' => [ReportStatus::Filed, true, true, IssueStateCategory::Unstarted, PublicStatus::Planned],
    'filed, issue started' => [ReportStatus::Filed, true, true, IssueStateCategory::Started, PublicStatus::InProgress],
    'resolved, issue done' => [ReportStatus::Resolved, true, true, IssueStateCategory::Done, PublicStatus::Completed],
    'resolved, issue cancelled' => [ReportStatus::Resolved, true, true, IssueStateCategory::Cancelled, PublicStatus::Closed],
]);

it('derives the public status from the status and the issue state', function (ReportStatus $status, bool $triaged, bool $hasIssue, ?IssueStateCategory $state, PublicStatus $expected): void {
    expect(app(PublicStatusResolver::class)->resolve($status, $triaged, $hasIssue, $state))->toBe($expected);
})->with('public status derivations');

it('maps issue states through heckler.public_status.map, falling back entry by entry', function (): void {
    config([
        'heckler.public_status.map.unstarted' => 'under_review',
        'heckler.public_status.map.started' => 'not-a-status',
    ]);
    $resolver = app(PublicStatusResolver::class);

    expect($resolver->forIssueState(IssueStateCategory::Unstarted))->toBe(PublicStatus::UnderReview)
        ->and($resolver->forIssueState(IssueStateCategory::Started))->toBe(PublicStatus::InProgress)
        ->and($resolver->forIssueState(IssueStateCategory::Done))->toBe(PublicStatus::Completed);
});

it('keeps the public status a filed report had when its issue is lost', function (): void {
    expect(app(PublicStatusResolver::class)->resolve(ReportStatus::Filed, true, true, null, PublicStatus::InProgress))
        ->toBe(PublicStatus::InProgress);
});

it('derives the public status on every save, whatever is written to it', function (): void {
    $report = ReportModel::factory()->filed()->create(['public_status' => PublicStatus::Closed]);

    expect($report->fresh()?->public_status)->toBe(PublicStatus::Planned);

    $report->update(['issue_state' => IssueStateCategory::Started]);

    expect($report->fresh()?->public_status)->toBe(PublicStatus::InProgress);
});

it('refuses a status change the table does not allow', function (): void {
    $report = ReportModel::factory()->create();

    $report->update(['status' => ReportStatus::Filed]);
})->throws(InvalidStatusTransitionException::class, 'A report cannot move from [received] to [filed].');

it('claims a report by a conditional update, counting the attempt', function (): void {
    $report = ReportModel::factory()->create();

    expect($report->claim([ReportStatus::Received, ReportStatus::Deferred, ReportStatus::Failed], ReportStatus::Triaging, countAttempt: true))->toBeTrue()
        ->and($report->status)->toBe(ReportStatus::Triaging)
        ->and($report->attempts)->toBe(1)
        ->and($report->fresh()?->status)->toBe(ReportStatus::Triaging);
});

it('loses the claim when the report already moved on', function (): void {
    $report = ReportModel::factory()->create();
    $stale = ReportModel::query()->findOrFail($report->id);

    expect($report->claim(ReportStatus::Received, ReportStatus::Triaging))->toBeTrue()
        ->and($stale->claim(ReportStatus::Received, ReportStatus::Dismissed))->toBeFalse()
        ->and($report->fresh()?->status)->toBe(ReportStatus::Triaging);
});

it('moves the public status with a claim, from the attributes it writes', function (): void {
    $report = ReportModel::factory()->awaitingReview()->create();

    $report->claim(ReportStatus::AwaitingReview, ReportStatus::Dismissed, ['public_note' => 'Thanks, we decided against it.']);

    expect($report->fresh()?->public_status)->toBe(PublicStatus::Closed)
        ->and($report->fresh()?->public_note)->toBe('Thanks, we decided against it.');
});

it('refuses to claim across a move the table does not allow', function (): void {
    ReportModel::factory()->create()->claim(ReportStatus::Received, ReportStatus::Filed);
})->throws(InvalidStatusTransitionException::class);
