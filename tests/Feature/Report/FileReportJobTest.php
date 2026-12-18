<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Actions\ApproveReportAction;
use RefactorCircus\Heckler\Domains\Report\Data\ApproveReportData;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Heckler\Domains\Report\Jobs\FileReportJob;
use RefactorCircus\Heckler\Domains\Report\Jobs\TriageReportJob;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRequestFailedException;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Heckler\Domains\Tracker\Values\NewIssue;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * The filing job (criteria 18, 19, 20): the allowed check, the outbound
 * cap, waiting for scans, the claim, the rate-limit release, review mode
 * and failing.
 */

beforeEach(function (): void {
    config(['heckler.filing.enabled' => true, 'heckler.pseudonym_key' => 'pseudonym-test-key']);
    $this->tracker = Heckler::fakeTracker();
});

function runFileJob(ReportModel $report, int $attempt = 1): FileReportJob
{
    $job = (new FileReportJob($report->id))->withFakeQueueInteractions();
    $job->job->attempts = $attempt;

    app()->call([$job, 'handle']);

    return $job;
}

function reportToFile(array $attributes = []): ReportModel
{
    return ReportModel::factory()->awaitingReview()->create(['status' => ReportStatus::Filing, ...$attributes]);
}

it('claims the report, counting the attempt, and files it', function (): void {
    $report = reportToFile(['attempts' => 1]);

    $job = runFileJob($report);

    $job->assertNotFailed();
    $job->assertNotReleased();
    expect($report->fresh())->status->toBe(ReportStatus::Filed)->attempts->toBe(2)->issue_key->toBe('FAKE-1');
});

it('defers, and never fails into failed_jobs, while filing is not allowed', function (array $config, ?Closure $gate): void {
    config($config);

    if ($gate !== null) {
        Heckler::gateUsing($gate);
    }

    $report = reportToFile();

    $job = runFileJob($report);

    $job->assertNotFailed();
    $job->assertNotReleased();
    $this->tracker->assertNothingWritten();
    expect($report->fresh())->status->toBe(ReportStatus::Deferred)->last_error->toBe('filing_off')->attempts->toBe(1);
})->with([
    'filing.enabled off' => [['heckler.filing.enabled' => false], null],
    'filing switch off' => [[], fn (string $switch): bool => $switch !== 'filing'],
    'feedback switch off' => [[], fn (string $switch): bool => $switch !== 'feedback'],
]);

it('defers on the null tracker', function (): void {
    app(TrackerManager::class)->swap(null);
    config(['heckler.tracker.driver' => 'null']);
    $report = reportToFile();

    runFileJob($report);

    expect($report->fresh()->status)->toBe(ReportStatus::Deferred);
});

it('does nothing for a report that is not filing, or gone', function (ReportStatus $status): void {
    $report = ReportModel::factory()->create(['status' => $status]);

    runFileJob($report);
    app()->call([(new FileReportJob('01jnotareport0000000000000'))->withFakeQueueInteractions(), 'handle']);

    $this->tracker->assertNothingWritten();
    expect($report->fresh()->status)->toBe($status);
})->with([ReportStatus::AwaitingReview, ReportStatus::Filed, ReportStatus::Dismissed]);

it('loses the claim when another run took the report since it was read', function (): void {
    $report = reportToFile(['attempts' => 1]);
    $stale = ReportModel::query()->find($report->id);
    ReportModel::query()->whereKey($report->id)->update(['attempts' => 2]);

    $job = (new FileReportJob($report->id))->withFakeQueueInteractions();
    $method = new ReflectionMethod($job, 'claim');

    expect($method->invoke($job, $stale, 1))->toBeFalse()
        ->and($method->invoke($job, $stale, 2))->toBeTrue()
        ->and($report->fresh()->attempts)->toBe(3);
});

it('defers with last_error cap once filing.max_per_hour reports were filed in the last hour', function (): void {
    config(['heckler.filing.max_per_hour' => 2]);
    ReportModel::factory()->filed()->count(2)->create(['filed_at' => Carbon::now()->subMinutes(20)]);
    ReportModel::factory()->filed()->create(['filed_at' => Carbon::now()->subMinutes(90)]);
    $report = reportToFile();

    runFileJob($report);

    $this->tracker->assertNothingWritten();
    expect($report->fresh())->status->toBe(ReportStatus::Deferred)->last_error->toBe('cap');
});

it('leaves the report filing and releases the job on a rate limit', function (): void {
    $this->tracker->rateLimitNext(90);
    $report = reportToFile();

    $job = runFileJob($report);

    $job->assertReleased(90);
    $job->assertNotFailed();
    expect($report->fresh()->status)->toBe(ReportStatus::Filing);
});

it('files no second issue when a create that timed out went through', function (): void {
    $report = reportToFile();
    $this->tracker->failNext(TrackerRequestFailedException::unreachable('fake', 'create', new RuntimeException('timed out')));

    expect(fn () => runFileJob($report))->toThrow(TrackerRequestFailedException::class);
    expect($report->fresh()->status)->toBe(ReportStatus::Filing);

    // The tracker made the issue although the answer never came back.
    $this->tracker->seed('FAKE-9', idempotencyKey: $report->idempotency_key);

    runFileJob($report, attempt: 2);

    expect($this->tracker->created())->toBe([])
        ->and($report->fresh())->status->toBe(ReportStatus::Filed)->issue_key->toBe('FAKE-9');
});

it('fails the report at once when the pseudonym key is missing', function (): void {
    config(['heckler.pseudonym_key' => null]);
    $report = reportToFile();

    FileReportJob::dispatchSync($report->id);

    $this->tracker->assertNothingWritten();
    expect($report->fresh())->status->toBe(ReportStatus::Failed)->last_error->toBe('PseudonymKeyMissingException');
});

it('fails the report after its last try, logging the reference and class only', function (): void {
    Log::spy();
    $report = reportToFile();

    (new FileReportJob($report->id))->failed(TrackerRequestFailedException::forStatus('fake', 'create', 500));

    expect($report->fresh())->status->toBe(ReportStatus::Failed)->last_error->toStartWith('TrackerRequestFailedException');
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['reference' => $report->reference, 'exception' => TrackerRequestFailedException::class]);
});

describe('attachments', function (): void {
    beforeEach(function (): void {
        Queue::fake();
    });

    it('waits for a pending scan, without spending a try', function (): void {
        $report = reportToFile();
        AttachmentModel::factory()->create(['report_id' => $report->id, 'scan_status' => ScanStatus::Pending]);

        $job = runFileJob($report);

        $job->assertNotReleased();
        $this->tracker->assertNothingWritten();
        expect($report->fresh())->status->toBe(ReportStatus::Filing)->attempts->toBe(1);
        Queue::assertPushed(FileReportJob::class, fn (FileReportJob $next): bool => $next->reportId === $report->id && $next->delay === FileReportJob::SCAN_POLL_SECONDS);
    });

    it('files without the unscanned files once scan_wait_minutes passed, and says so', function (): void {
        $report = reportToFile();
        AttachmentModel::factory()->create(['report_id' => $report->id, 'scan_status' => ScanStatus::Pending, 'created_at' => Carbon::now()->subMinutes(31)]);

        runFileJob($report);

        Queue::assertNothingPushed();
        $this->tracker->assertCreated(fn (NewIssue $issue): bool => str_contains($issue->body->toPlainText(), '1 attachment(s) not forwarded: their scan did not finish in time.'));
    });

    it('does not wait while require_clean_scan is off', function (): void {
        config(['heckler.attachments.require_clean_scan' => false]);
        $report = reportToFile();
        AttachmentModel::factory()->create(['report_id' => $report->id, 'scan_status' => ScanStatus::Pending]);

        runFileJob($report);

        expect($report->fresh()->status)->toBe(ReportStatus::Filed);
    });

    it('parks a report with an infected file for a person, never forwarding it', function (): void {
        $report = reportToFile(['reviewed_at' => Carbon::now()->subHour()]);
        AttachmentModel::factory()->infected()->create(['report_id' => $report->id, 'scanned_at' => Carbon::now()->subMinutes(5)]);

        runFileJob($report);

        $this->tracker->assertNothingWritten();
        expect($report->fresh())->status->toBe(ReportStatus::AwaitingReview)->last_error->toBe('attachment_infected');
    });

    it('files without the infected file once a reviewer approved it after the scan', function (): void {
        $report = reportToFile(['reviewed_at' => Carbon::now()]);
        AttachmentModel::factory()->infected()->create(['report_id' => $report->id, 'scanned_at' => Carbon::now()->subMinutes(5)]);

        runFileJob($report);

        expect($this->tracker->attachments())->toBe([])
            ->and($report->fresh()->status)->toBe(ReportStatus::Filed);
        $this->tracker->assertCreated(fn (NewIssue $issue): bool => str_contains($issue->body->toPlainText(), '1 attachment(s) not forwarded: they did not pass the scan.'));
    });
});

describe('review mode', function (): void {
    it('parks at awaiting_review, and approval files with the reviewer\'s overrides', function (): void {
        config(['heckler.triage.apply_priority' => true]);
        Heckler::fakeTriage([['type' => 'bug', 'priority' => 'low', 'summary' => 'Export broken']]);
        $report = ReportModel::factory()->create();

        app()->call([(new TriageReportJob($report->id))->withFakeQueueInteractions(), 'handle']);

        expect($report->fresh()->status)->toBe(ReportStatus::AwaitingReview);
        $this->tracker->assertNothingWritten();

        // The sync queue runs the filing job the approval queues.
        app(ApproveReportAction::class)->execute($report->fresh(), ApproveReportData::from(['type' => 'idea', 'priority' => 'urgent', 'summary' => 'Export to CSV']), admin('Reviewer'));

        $this->tracker->assertCreated(fn (NewIssue $issue): bool => $issue->trackerType === 'Story' && $issue->priority === 'urgent' && $issue->summary === 'Export to CSV');
        expect($report->fresh())->status->toBe(ReportStatus::Filed)->type->toBe('idea');
    });

    it('refuses a reviewer\'s duplicate key outside the target, filing new', function (): void {
        $report = ReportModel::factory()->awaitingReview()->create();

        app(ApproveReportAction::class)->execute($report, ApproveReportData::from(['decision' => 'duplicate', 'duplicate_of' => 'OTHER-1']), admin('Reviewer'));

        expect($this->tracker->comments())->toBe([])
            ->and($this->tracker->created())->toHaveCount(1)
            ->and($report->fresh())->status->toBe(ReportStatus::Filed)->outcome->toBe(TriageOutcome::New)->issue_key->toBe('FAKE-1');
    });

    it('comments on a reviewer\'s duplicate key inside the target', function (): void {
        $this->tracker->seed('FAKE-5');
        $report = ReportModel::factory()->awaitingReview()->create();

        app(ApproveReportAction::class)->execute($report, ApproveReportData::from(['decision' => 'duplicate', 'duplicate_of' => 'FAKE-5']), admin('Reviewer'));

        $this->tracker->assertCommented('FAKE-5');
        expect($report->fresh())->outcome->toBe(TriageOutcome::Duplicate)->issue_key->toBe('FAKE-5');
    });
});
