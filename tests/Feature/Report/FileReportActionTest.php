<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Actions\FileReportAction;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Heckler\Domains\Report\Events\ReportFiledActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportFilingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueResolution;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use RefactorCircus\Heckler\Domains\Tracker\Values\NewIssue;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * Filing (criteria 20, 21, 61): every tracker write, the idempotency
 * lookup, duplicates verified before a comment, links, attachments, the
 * issue body and redaction before anything leaves.
 */

beforeEach(function (): void {
    config(['heckler.pseudonym_key' => 'pseudonym-test-key']);
    $this->tracker = Heckler::fakeTracker();
});

function fileReport(ReportModel $report, ?TriageDecision $decision = null): ReportModel
{
    return app(FileReportAction::class)->execute($report, $decision ?? new TriageDecision(type: 'bug', sentiment: 'negative', priority: 'high', summary: 'Export does nothing', reasoning: 'A clear defect.'));
}

function filingReport(array $attributes = []): ReportModel
{
    return ReportModel::factory()->awaitingReview()->create(['status' => ReportStatus::Filing, ...$attributes]);
}

it('files a new issue with the type\'s tracker type and the idempotency key, and records it in one update', function (): void {
    Event::fake([ReportFilingActionEvent::class, ReportFiledActionEvent::class]);
    $report = filingReport(['type' => 'idea']);

    fileReport($report);

    $this->tracker->assertCreated(fn (NewIssue $issue): bool => $issue->summary === 'Export does nothing'
        && $issue->trackerType === 'Story'
        && $issue->labels === []
        && $issue->priority === null
        && $issue->idempotencyKey === $report->idempotency_key);

    expect($report->fresh())
        ->status->toBe(ReportStatus::Filed)
        ->public_status->toBe(PublicStatus::Planned)
        ->outcome->toBe(TriageOutcome::New)
        ->tracker->toBe('fake')
        ->issue_key->toBe('FAKE-1')
        ->issue_id->not->toBeNull()
        ->issue_url->toBe('https://tracker.test/browse/FAKE-1')
        ->issue_state->toBe(IssueStateCategory::Unstarted)
        ->filed_at->not->toBeNull()
        ->issue_comment_id->toBeNull();

    Event::assertDispatched(ReportFilingActionEvent::class, fn (ReportFilingActionEvent $event): bool => $event->reference === $report->reference && $event->decision === 'new');
    Event::assertDispatched(ReportFiledActionEvent::class, fn (ReportFiledActionEvent $event): bool => $event->issueKey === 'FAKE-1' && $event->outcome === TriageOutcome::New && ! $event->alreadyFiled);
});

it('sends the triage priority only while triage.apply_priority is on', function (): void {
    config(['heckler.triage.apply_priority' => true]);

    fileReport(filingReport());

    $this->tracker->assertCreated(fn (NewIssue $issue): bool => $issue->priority === 'high');
});

it('records an issue already filed under the idempotency key and writes nothing', function (): void {
    Event::fake([ReportFiledActionEvent::class]);
    $report = filingReport();
    $this->tracker->seed('FAKE-77', idempotencyKey: $report->idempotency_key);

    fileReport($report);

    $this->tracker->assertNothingWritten();
    expect($report->fresh())->status->toBe(ReportStatus::Filed)->issue_key->toBe('FAKE-77')->outcome->toBe(TriageOutcome::New);
    Event::assertDispatched(ReportFiledActionEvent::class, fn (ReportFiledActionEvent $event): bool => $event->alreadyFiled);
});

it('comments on the open issue a verified duplicate repeats, storing the comment id and copying its state', function (): void {
    $this->tracker->seed('FAKE-12', IssueStateCategory::Started);
    $report = filingReport(['message' => 'Export still broken, mail ada@example.com']);

    fileReport($report, new TriageDecision(outcome: 'duplicate', duplicateOf: 'FAKE-12', type: 'bug', sentiment: 'negative', priority: 'normal', summary: 'Export'));

    expect($this->tracker->created())->toBe([]);
    $this->tracker->assertCommented('FAKE-12', fn (IssueBody $body): bool => str_contains($body->toPlainText(), 'Reported again')
        && str_contains($body->toPlainText(), 'Export still broken, mail [redacted:email]')
        && str_contains($body->toPlainText(), 'Triage: type bug, sentiment negative, priority normal.')
        && ! str_contains($body->toPlainText(), 'ada@example.com'));

    expect($report->fresh())
        ->status->toBe(ReportStatus::Filed)
        ->outcome->toBe(TriageOutcome::Duplicate)
        ->issue_key->toBe('FAKE-12')
        ->issue_comment_id->toBe($this->tracker->comments()[0]['id'])
        ->issue_state->toBe(IssueStateCategory::Started)
        ->public_status->toBe(PublicStatus::InProgress)
        ->related_key->toBeNull();
});

it('files an unverified duplicate as new', function (string $case): void {
    if ($case === 'closed') {
        $this->tracker->seed('FAKE-12', IssueStateCategory::Done, IssueResolution::Completed);
    }

    if ($case === 'lost') {
        $this->tracker->seed('FAKE-12');
        $this->tracker->lose('FAKE-12');
    }

    $report = filingReport();

    fileReport($report, new TriageDecision(outcome: 'duplicate', duplicateOf: $case === 'outside the target' ? 'OTHER-5' : 'FAKE-12', type: 'bug', summary: 'Export'));

    expect($this->tracker->comments())->toBe([])
        ->and($this->tracker->created())->toHaveCount(1)
        ->and($report->fresh())->outcome->toBe(TriageOutcome::New)->related_key->toBeNull();
})->with(['closed', 'lost', 'outside the target']);

it('links a related issue where the tracker can', function (): void {
    $tracker = Heckler::fakeTracker([TrackerCapability::LinksIssues]);
    $tracker->seed('FAKE-3');
    $report = filingReport();

    fileReport($report, new TriageDecision(relatedTo: 'FAKE-3', type: 'bug', summary: 'Export'));

    $tracker->assertLinked('FAKE-1', 'FAKE-3');
    $tracker->assertCreated(fn (NewIssue $issue): bool => ! str_contains($issue->body->toPlainText(), 'Possibly related'));
    expect($report->fresh()->related_key)->toBe('FAKE-3');
});

it('reports and swallows a failed link', function (): void {
    $tracker = Heckler::fakeTracker([TrackerCapability::LinksIssues]);
    $report = filingReport();

    // FAKE-404 is not in the target, so the write guard refuses the link.
    fileReport($report, new TriageDecision(relatedTo: 'FAKE-404', type: 'bug', summary: 'Export'));

    expect($tracker->links())->toBe([])
        ->and($report->fresh())->status->toBe(ReportStatus::Filed)->issue_key->toBe('FAKE-1');
});

it('names the related issue in the body where the tracker cannot link', function (): void {
    fileReport(filingReport(), new TriageDecision(relatedTo: 'FAKE-3', type: 'bug', summary: 'Export'));

    $this->tracker->assertCreated(fn (NewIssue $issue): bool => str_contains($issue->body->toPlainText(), 'Possibly related: FAKE-3'));
    expect($this->tracker->links())->toBe([]);
});

function storedAttachment(ReportModel $report, ScanStatus $status, string $name = 'screen.png'): AttachmentModel
{
    $path = 'heckler/attachments/'.Str::random(40).'.png';
    Storage::disk('local')->put($path, testImage());

    return AttachmentModel::factory()->create([
        'report_id' => $report->id, 'disk' => 'local', 'path' => $path, 'name' => $name, 'mime' => 'image/png', 'scan_status' => $status,
    ]);
}

describe('attachments', function (): void {
    beforeEach(function (): void {
        Storage::fake('local');
    });

    it('uploads the clean files and stores the tracker\'s attachment ids', function (): void {
        $tracker = Heckler::fakeTracker([TrackerCapability::UploadsAttachments]);
        $report = filingReport();
        $clean = storedAttachment($report, ScanStatus::Clean);
        $unscanned = storedAttachment($report, ScanStatus::Unscanned, 'other.png');

        fileReport($report);

        expect($tracker->attachments())->toHaveCount(1)
            ->and($tracker->attachments()[0]['file']->name)->toBe('screen.png')
            ->and($clean->fresh()->tracker_attachment_id)->toBe($tracker->attachments()[0]['id'])
            ->and($unscanned->fresh()->tracker_attachment_id)->toBeNull();
        $tracker->assertCreated(fn (NewIssue $issue): bool => str_contains($issue->body->toPlainText(), '1 attachment(s) not forwarded: they did not pass the scan.'));
    });

    it('counts the files in the body where the tracker cannot upload, never linking them', function (): void {
        $report = filingReport();
        storedAttachment($report, ScanStatus::Clean);
        storedAttachment($report, ScanStatus::Clean, 'second.png');

        fileReport($report);

        $this->tracker->assertCreated(fn (NewIssue $issue): bool => str_contains($issue->body->toPlainText(), '2 attachment(s) in the feedback inbox.')
            && ! str_contains($issue->body->toPlainText(), 'screen.png')
            && ! str_contains($issue->body->toPlainText(), 'http'));
    });

    it('forwards unscanned files while require_clean_scan is off, and never an infected one', function (): void {
        config(['heckler.attachments.require_clean_scan' => false]);
        $tracker = Heckler::fakeTracker([TrackerCapability::UploadsAttachments]);
        $report = filingReport();
        storedAttachment($report, ScanStatus::Unscanned);
        storedAttachment($report, ScanStatus::Infected, 'virus.png');

        fileReport($report);

        expect(array_map(fn (array $upload): string => $upload['file']->name, $tracker->attachments()))->toBe(['screen.png']);
    });
});

it('builds the issue from the redacted report: message, context facts, triage', function (): void {
    Heckler::factsUsing(fn (): array => ['Plan' => 'Pro, owner bob@example.com', 'Region' => null]);
    $report = filingReport([
        'message' => 'Export fails. My card 4111 1111 1111 1111 and password=hunter2',
        'page' => 'https://app.test/orders/7?token=abc123#x',
        'server' => 'acme',
        'user_agent' => 'Firefox/130',
        'metadata' => ['app_version' => '4.2', 'contact' => 'eve@example.com'],
    ]);

    fileReport($report);

    $created = $this->tracker->created()[0];
    $text = $created->body->toPlainText();

    expect($text)
        ->toContain('Report')
        ->toContain('Export fails. My card [redacted:card] and password=[redacted:secret]')
        ->toContain('Reference: '.$report->reference)
        ->toContain('Type: bug')
        ->toContain('Surface: api')
        ->toContain('Server: acme')
        ->toContain('Page: /orders/7')
        ->toContain('Client: Firefox/130')
        ->toContain('Submitted: '.$report->submitted_at?->toIso8601String())
        ->toContain('app_version: 4.2')
        ->toContain('contact: [redacted:email]')
        ->toContain('Plan: Pro, owner [redacted:email]')
        ->toContain('Region: —')
        ->toContain('Triage')
        ->toContain('Sentiment: negative')
        ->toContain('A clear defect.')
        ->not->toContain('4111')
        ->not->toContain('hunter2')
        ->not->toContain('token=abc123')
        ->not->toContain('@example.com');
});

it('summarises from the redacted message when the decision has no summary', function (): void {
    fileReport(filingReport(['message' => 'Write to ada@example.com about the export.']), new TriageDecision(summary: ''));

    $this->tracker->assertCreated(fn (NewIssue $issue): bool => $issue->summary === 'Write to [redacted:email] about the export.');
});
