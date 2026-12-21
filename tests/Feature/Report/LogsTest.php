<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Queue as BaseQueue;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Actions\SubmitReportAction;
use RefactorCircus\Heckler\Domains\Report\Data\SubmitReportData;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Jobs\FileReportJob;
use RefactorCircus\Heckler\Domains\Report\Jobs\TriageReportJob;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * No log line, job payload or event property the pipeline writes holds the
 * report's message, metadata, public note, attachment names or the
 * reporter's identity (criterion 25), on the success and failure paths of
 * both jobs.
 */

const LEAK_MARKERS = ['MARKER-MESSAGE-7731', 'MARKER-METADATA-7731', 'MARKER-NOTE-7731', 'MARKER-FILE-7731', 'Marker Person', 'marker-person@example.com'];

beforeEach(function (): void {
    config(['heckler.pseudonym_key' => 'pseudonym-test-key', 'heckler.filing.enabled' => true, 'heckler.filing.mode' => 'auto', 'heckler.triage.fail_open' => false]);
    Storage::fake('local');
    $this->tracker = Heckler::fakeTracker();
    $this->written = [];

    Event::listen(MessageLogged::class, function (MessageLogged $log): void {
        $this->written[] = 'log: '.$log->message.' '.json_encode($log->context);
    });

    Event::listen('*', function (string $name, array $payload): void {
        foreach ($payload as $event) {
            if (is_object($event) && str_starts_with($event::class, 'RefactorCircus\\Heckler\\') && str_ends_with($event::class, 'ActionEvent')) {
                $this->written[] = 'event: '.$event::class.' '.json_encode(get_object_vars($event));
            }
        }
    });

    BaseQueue::createPayloadUsing(function (?string $connection, ?string $queue, array $payload): array {
        $this->written[] = 'job: '.json_encode($payload);

        return [];
    });
});

afterEach(function (): void {
    BaseQueue::createPayloadUsing(null);
});

/**
 * A report holding every marker, from a reporter whose name and email are
 * markers too, with a clean attachment named as one.
 */
function markedReport(array $attributes = []): ReportModel
{
    $reporter = user('Marker Person');
    $report = ReportModel::factory()->by($reporter)->create([
        'type' => 'bug',
        'message' => 'MARKER-MESSAGE-7731 the export button does nothing.',
        'metadata' => ['note' => 'MARKER-METADATA-7731'],
        'public_note' => 'MARKER-NOTE-7731',
        ...$attributes,
    ]);

    Storage::disk('local')->put('heckler/attachments/a.png', testImage());
    AttachmentModel::factory()->create(['report_id' => $report->id, 'path' => 'heckler/attachments/a.png', 'name' => 'MARKER-FILE-7731.png', 'scan_status' => ScanStatus::Clean]);

    return $report;
}

function assertNothingLeaked(array $written): void
{
    expect($written)->not->toBeEmpty();

    foreach (LEAK_MARKERS as $marker) {
        foreach ($written as $line) {
            expect($line)->not->toContain($marker);
        }
    }
}

it('leaks nothing when both jobs succeed', function (): void {
    Heckler::fakeTriage([['type' => 'bug', 'summary' => 'Export does nothing']]);
    $report = markedReport();

    TriageReportJob::dispatchSync($report->id);

    expect($report->fresh()->status)->toBe(ReportStatus::Filed);
    expect(collect($this->written)->contains(fn (string $line): bool => str_starts_with($line, 'job: ') && str_contains($line, 'FileReportJob')))->toBeTrue();
    assertNothingLeaked($this->written);
});

it('leaks nothing from a submit through the queue', function (): void {
    Heckler::fakeTriage([['type' => 'bug', 'summary' => 'Export does nothing']]);

    app(SubmitReportAction::class)->execute(SubmitReportData::from([
        'message' => 'MARKER-MESSAGE-7731 the export button does nothing.',
        'metadata' => ['note' => 'MARKER-METADATA-7731'],
    ]), user('Marker Person'));

    assertNothingLeaked($this->written);
});

it('leaks nothing when triage fails', function (): void {
    Heckler::fakeTriage([new RuntimeException('provider echoed MARKER-MESSAGE-7731')]);
    $report = markedReport();

    expect(fn () => TriageReportJob::dispatchSync($report->id))->toThrow(RuntimeException::class);

    (new TriageReportJob($report->id))->failed(new RuntimeException('provider echoed MARKER-MESSAGE-7731'));

    expect($report->fresh()->status)->toBe(ReportStatus::Failed);
    assertNothingLeaked($this->written);
});

it('leaks nothing when filing fails', function (): void {
    $report = markedReport(['status' => ReportStatus::Filing, 'triaged_at' => now()]);
    $this->tracker->failNext(new RuntimeException('tracker echoed MARKER-MESSAGE-7731'));

    expect(fn () => FileReportJob::dispatchSync($report->id))->toThrow(RuntimeException::class);

    expect($report->fresh())->status->toBe(ReportStatus::Failed)->last_error->toBe('RuntimeException');
    assertNothingLeaked($this->written);
});
