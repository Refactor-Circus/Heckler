<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RefactorCircus\Heckler\Domains\Report\Enums\Flag;
use RefactorCircus\Heckler\Domains\Report\Enums\Priority;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\Sentiment;
use RefactorCircus\Heckler\Domains\Report\Events\ReportKeptInInboxActionEvent;
use RefactorCircus\Heckler\Domains\Report\Jobs\FileReportJob;
use RefactorCircus\Heckler\Domains\Report\Jobs\TriageReportJob;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * The triage job (criteria 12, 12a, 17, 43, 44): the claim, the record it
 * keeps beside the reporter's type, the routing, the rate-limit release,
 * the retries and failing open.
 */

beforeEach(function (): void {
    $this->tracker = Heckler::fakeTracker();
    Queue::fake([FileReportJob::class]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function scriptedTriage(array $overrides = []): array
{
    return [
        'outcome' => 'new',
        'related_to' => 'FAKE-3',
        'type' => 'idea',
        'sentiment' => 'negative',
        'priority' => 'high',
        'flag' => 'none',
        'summary' => 'Export does nothing',
        'reasoning' => 'A clear defect.',
        ...$overrides,
    ];
}

/**
 * Run the job as the worker's try number `$attempt` of `heckler.pipeline.tries`.
 */
function runTriageJob(ReportModel $report, int $attempt = 1): TriageReportJob
{
    $job = (new TriageReportJob($report->id))->withFakeQueueInteractions();
    $job->job->attempts = $attempt;

    app()->call([$job, 'handle']);

    return $job;
}

it('claims a received report, counts the attempt and records the classification beside the reporter\'s type', function (): void {
    Heckler::fakeTriage([scriptedTriage()]);
    $report = ReportModel::factory()->create(['type' => 'bug']);

    runTriageJob($report);

    expect($report->fresh())
        ->status->toBe(ReportStatus::AwaitingReview)
        ->public_status->toBe(PublicStatus::UnderReview)
        ->attempts->toBe(1)
        ->type->toBe('bug')
        ->suggested_type->toBe('idea')
        ->sentiment->toBe(Sentiment::Negative)
        ->priority->toBe(Priority::High)
        ->flag->toBeNull()
        ->summary->toBe('Export does nothing')
        ->reasoning->toBe('A clear defect.')
        ->triaged_at->not->toBeNull()
        ->decision->toBe(['outcome' => 'new', 'duplicate_of' => null, 'related_to' => 'FAKE-3', 'by' => 'triage']);
});

it('claims deferred and failed reports too', function (ReportStatus $status): void {
    Heckler::fakeTriage([scriptedTriage()]);
    $report = ReportModel::factory()->create(['status' => $status, 'attempts' => 2]);

    runTriageJob($report);

    expect($report->fresh())->status->toBe(ReportStatus::AwaitingReview)->attempts->toBe(3);
})->with([ReportStatus::Deferred, ReportStatus::Failed]);

it('does nothing when it loses the claim', function (ReportStatus $status): void {
    $triage = Heckler::fakeTriage([scriptedTriage()]);
    $report = ReportModel::factory()->create(['status' => $status]);

    runTriageJob($report);

    expect($report->fresh())->status->toBe($status)->attempts->toBe(0);
    $triage->assertNothingTriaged();
})->with([ReportStatus::Triaging, ReportStatus::AwaitingReview, ReportStatus::Dismissed, ReportStatus::Filing]);

it('does nothing for a report that is gone or while the feedback switch is off', function (): void {
    $triage = Heckler::fakeTriage();
    $report = ReportModel::factory()->create();
    Heckler::gateUsing(fn (string $switch): bool => $switch !== 'feedback');

    runTriageJob($report);
    app()->call([(new TriageReportJob('01jnotareport0000000000000'))->withFakeQueueInteractions(), 'handle']);

    expect($report->fresh()->status)->toBe(ReportStatus::Received);
    $triage->assertNothingTriaged();
});

describe('routing', function (): void {
    beforeEach(function (): void {
        config(['heckler.filing.enabled' => true, 'heckler.filing.mode' => 'auto']);
    });

    it('parks a flagged report and never files it', function (string $flag): void {
        Heckler::fakeTriage([scriptedTriage(['flag' => $flag])]);
        $report = ReportModel::factory()->create();

        runTriageJob($report);

        expect($report->fresh())->status->toBe(ReportStatus::Flagged)->flag->toBe(Flag::from($flag));
        Queue::assertNothingPushed();
        $this->tracker->assertNothingWritten();
    })->with(['spam', 'abuse']);

    it('keeps a type that does not file in the inbox, with no tracker call, and tells the host', function (): void {
        Event::fake([ReportKeptInInboxActionEvent::class]);
        Heckler::fakeTriage([scriptedTriage(['type' => 'question'])]);
        $report = ReportModel::factory()->create(['type' => 'question']);

        runTriageJob($report);

        expect($report->fresh())
            ->status->toBe(ReportStatus::Filed)
            ->public_status->toBe(PublicStatus::Completed)
            ->issue_key->toBeNull()
            ->tracker->toBeNull();
        Queue::assertNothingPushed();
        $this->tracker->assertNothingWritten();
        Event::assertDispatched(ReportKeptInInboxActionEvent::class, fn (ReportKeptInInboxActionEvent $event): bool => $event->reference === $report->reference
            && $event->type === 'question'
            && array_keys(get_object_vars($event)) === ['reference', 'type']);
    });

    it('waits for review with the null tracker, whatever the mode', function (): void {
        app(TrackerManager::class)->swap(null);
        config(['heckler.tracker.driver' => 'null']);
        Heckler::fakeTriage([scriptedTriage()]);
        $report = ReportModel::factory()->create();

        runTriageJob($report);

        expect($report->fresh())->status->toBe(ReportStatus::AwaitingReview)->suggested_type->toBe('idea');
        Queue::assertNothingPushed();
    });

    it('waits for review in review mode', function (): void {
        config(['heckler.filing.mode' => 'review']);
        Heckler::fakeTriage([scriptedTriage()]);
        $report = ReportModel::factory()->create();

        runTriageJob($report);

        expect($report->fresh()->status)->toBe(ReportStatus::AwaitingReview);
        Queue::assertNothingPushed();
    });

    it('moves to filing and queues the filing job in auto mode', function (): void {
        Heckler::fakeTriage([scriptedTriage()]);
        $report = ReportModel::factory()->create();

        runTriageJob($report);

        expect($report->fresh()->status)->toBe(ReportStatus::Filing);
        Queue::assertPushed(FileReportJob::class, fn (FileReportJob $job): bool => $job->reportId === $report->id);
    });

    it('defers in auto mode while filing is not allowed', function (array $config, ?Closure $gate): void {
        config($config);

        if ($gate !== null) {
            Heckler::gateUsing($gate);
        }

        Heckler::fakeTriage([scriptedTriage()]);
        $report = ReportModel::factory()->create();

        runTriageJob($report);

        expect($report->fresh()->status)->toBe(ReportStatus::Deferred);
        Queue::assertNothingPushed();
    })->with([
        'filing.enabled off' => [['heckler.filing.enabled' => false], null],
        'filing switch off' => [[], fn (string $switch): bool => $switch !== 'filing'],
    ]);
});

it('carries on untriaged while triage is off, without a suggested type', function (): void {
    config(['heckler.triage.enabled' => false]);
    $triage = Heckler::fakeTriage([scriptedTriage()]);
    $report = ReportModel::factory()->create(['message' => 'Mail me at ada@example.com about the export.']);

    runTriageJob($report);

    expect($report->fresh())
        ->status->toBe(ReportStatus::AwaitingReview)
        ->suggested_type->toBeNull()
        ->sentiment->toBeNull()
        ->priority->toBeNull()
        ->summary->toBe('Mail me at [redacted:email] about the export.')
        ->triaged_at->not->toBeNull();
    $triage->assertNothingTriaged();
});

it('puts the report back to received and releases the job on a rate limit', function (): void {
    Heckler::fakeTriage([new TrackerRateLimitedException(42)]);
    $report = ReportModel::factory()->create();

    $job = runTriageJob($report);

    $job->assertReleased(42);
    expect($report->fresh())->status->toBe(ReportStatus::Received)->attempts->toBe(1);
});

it('puts the report back and retries after an error before its last try', function (): void {
    Heckler::fakeTriage([new RuntimeException('provider is down')]);
    $report = ReportModel::factory()->create();

    expect(fn () => runTriageJob($report, attempt: 1))->toThrow(RuntimeException::class, 'provider is down');

    expect($report->fresh()->status)->toBe(ReportStatus::Received);
});

it('fails open after its last try', function (): void {
    Heckler::fakeTriage([new RuntimeException('provider is down')]);
    $report = ReportModel::factory()->create();

    runTriageJob($report, attempt: 3);

    expect($report->fresh())->status->toBe(ReportStatus::AwaitingReview)->suggested_type->toBeNull()->triaged_at->not->toBeNull();
});

it('fails the report after its last try when failing open is off, logging the reference and class only', function (): void {
    config(['heckler.triage.fail_open' => false]);
    Log::spy();
    Heckler::fakeTriage([new RuntimeException('provider is down')]);
    $report = ReportModel::factory()->create();

    expect(fn () => runTriageJob($report, attempt: 3))->toThrow(RuntimeException::class);
    expect($report->fresh()->status)->toBe(ReportStatus::Triaging);

    (new TriageReportJob($report->id))->failed(new RuntimeException('provider is down', 503));

    expect($report->fresh())->status->toBe(ReportStatus::Failed)->last_error->toBe('RuntimeException:503');
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['reference' => $report->reference, 'exception' => RuntimeException::class]);
});

it('fails a report left waiting in received after its rate-limit releases ran out', function (): void {
    $report = ReportModel::factory()->create(['attempts' => 3]);

    (new TriageReportJob($report->id))->failed(new TrackerRateLimitedException(60));

    expect($report->fresh())->status->toBe(ReportStatus::Failed)->last_error->toBe('TrackerRateLimitedException:429');
});

it('runs on the pipeline\'s connection, queue, tries and backoff', function (): void {
    config(['heckler.pipeline' => ['connection' => 'redis', 'queue' => 'feedback', 'tries' => 5, 'backoff' => [10, 20, 40]]]);

    $job = new TriageReportJob('01JREPORT');

    expect($job)->connection->toBe('redis')->queue->toBe('feedback')->tries->toBe(5)->backoff->toBe([10, 20, 40]);
});

it('never overwrites the reporter\'s type with the suggested one', function (): void {
    Heckler::fakeTriage([new TriageDecision(type: 'bug', priority: 'urgent', summary: 'x')]);
    $report = ReportModel::factory()->idea()->create();

    runTriageJob($report);

    expect($report->fresh())->type->toBe('idea')->suggested_type->toBe('bug');
});
