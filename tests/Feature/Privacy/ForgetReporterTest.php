<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Actions\ForgetReporterAction;
use RefactorCircus\Heckler\Domains\Report\Data\ReporterData;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterForgettingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterForgottenActionEvent;
use RefactorCircus\Heckler\Domains\Report\Jobs\RedactTrackerCopyJob;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Heckler\Domains\Tracker\Testing\FakeTracker;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * Erasing a reporter (criterion 73, decision Q-7): their reports and
 * files go; what Heckler wrote to the tracker is redacted where the driver
 * can edit it, and the rest is named for the host.
 */

beforeEach(function (): void {
    Storage::fake('local');
    config(['heckler.filing.enabled' => true]);
});

/**
 * Ada's reports: an issue Heckler created, a comment it posted, a
 * duplicate with no comment id, and one never filed with a file attached.
 * Grace has one report too.
 *
 * @return array{morph: array{type: string, id: string}, created: ReportModel, commented: ReportModel, uncommented: ReportModel, inbox: ReportModel, stranger: ReportModel, files: list<string>, strangerFile: string}
 */
function reportsToForget(?FakeTracker $tracker = null): array
{
    $ada = user();
    $created = ReportModel::factory()->filed()->by($ada)->create(['issue_key' => 'FAKE-1']);
    $commented = ReportModel::factory()->duplicate('FAKE-2')->by($ada)->create(['issue_comment_id' => '10001']);
    $uncommented = ReportModel::factory()->duplicate('FAKE-3')->by($ada)->create(['issue_comment_id' => null]);
    $inbox = ReportModel::factory()->by($ada)->create();
    $stranger = ReportModel::factory()->filed()->by(user('Grace Hopper'))->create(['issue_key' => 'FAKE-4']);

    $files = [];
    foreach ([$created, $inbox] as $report) {
        $attachment = AttachmentModel::factory()->clean()->create(['report_id' => $report->id]);
        Storage::disk('local')->put($attachment->path, 'bytes');
        $files[] = $attachment->path;
    }

    $strangerAttachment = AttachmentModel::factory()->clean()->create(['report_id' => $stranger->id]);
    Storage::disk('local')->put($strangerAttachment->path, 'bytes');

    foreach (['FAKE-1', 'FAKE-2', 'FAKE-3', 'FAKE-4'] as $key) {
        $tracker?->seed($key);
    }

    return [
        'morph' => ReportModel::morphOf($ada),
        'created' => $created,
        'commented' => $commented,
        'uncommented' => $uncommented,
        'inbox' => $inbox,
        'stranger' => $stranger,
        'files' => $files,
        'strangerFile' => $strangerAttachment->path,
    ];
}

/**
 * @param  array{type: string, id: string}  $morph
 * @return array{reports: int, attachments: int, redaction_queued: list<string>, left_for_host: list<string>}
 */
function forget(array $morph): array
{
    return app(ForgetReporterAction::class)->execute(new ReporterData($morph['type'], $morph['id']));
}

it('deletes every report and file of the user, and no one else\'s', function (): void {
    Queue::fake();
    Heckler::fakeTracker([TrackerCapability::RedactsContent]);
    $ada = reportsToForget();

    $result = forget($ada['morph']);

    expect($result['reports'])->toBe(4)
        ->and($result['attachments'])->toBe(2)
        ->and(ReportModel::query()->pluck('reference')->all())->toBe([$ada['stranger']->reference])
        ->and(AttachmentModel::query()->count())->toBe(1);

    Storage::disk('local')->assertMissing($ada['files']);
    Storage::disk('local')->assertExists($ada['strangerFile']);
});

it('queues a redaction of each copy Heckler wrote when the driver can edit it, and names the rest', function (): void {
    Queue::fake();
    Event::fake([ReporterForgettingActionEvent::class, ReporterForgottenActionEvent::class]);
    Heckler::fakeTracker([TrackerCapability::RedactsContent]);
    $ada = reportsToForget();

    $result = forget($ada['morph']);

    expect($result['redaction_queued'])->toBe(['FAKE-1', 'FAKE-2'])
        ->and($result['left_for_host'])->toBe(['FAKE-3']);

    Queue::assertPushed(RedactTrackerCopyJob::class, 2);
    Queue::assertPushed(RedactTrackerCopyJob::class, fn (RedactTrackerCopyJob $job): bool => $job->issueKey === 'FAKE-1' && $job->commentId === null && $job->tracker === 'fake');
    Queue::assertPushed(RedactTrackerCopyJob::class, fn (RedactTrackerCopyJob $job): bool => $job->issueKey === 'FAKE-2' && $job->commentId === '10001');

    Event::assertDispatched(ReporterForgettingActionEvent::class, fn (ReporterForgettingActionEvent $event): bool => $event->userType === $ada['morph']['type'] && $event->userId === $ada['morph']['id']);
    Event::assertDispatched(ReporterForgottenActionEvent::class, fn (ReporterForgottenActionEvent $event): bool => $event->reports === 4
        && $event->attachments === 2
        && $event->redactionQueued === ['FAKE-1', 'FAKE-2']
        && $event->leftForHost === ['FAKE-3']
        && ! str_contains((string) json_encode(get_object_vars($event)), 'export button'));
});

it('leaves every copy for the host when the driver cannot redact', function (): void {
    Queue::fake();
    Heckler::fakeTracker();
    $ada = reportsToForget();

    $result = forget($ada['morph']);

    expect($result['redaction_queued'])->toBe([])
        ->and($result['left_for_host'])->toBe(['FAKE-1', 'FAKE-2', 'FAKE-3']);
    Queue::assertNotPushed(RedactTrackerCopyJob::class);
});

it('leaves every copy for the host while filing is off', function (string $switch): void {
    Queue::fake();
    Heckler::fakeTracker([TrackerCapability::RedactsContent]);
    $switch === 'config'
        ? config(['heckler.filing.enabled' => false])
        : Heckler::gateUsing(fn (string $name): bool => $name !== 'filing');
    $ada = reportsToForget();

    expect(forget($ada['morph'])['left_for_host'])->toBe(['FAKE-1', 'FAKE-2', 'FAKE-3']);
    Queue::assertNotPushed(RedactTrackerCopyJob::class);
})->with(['config', 'gate']);

it('replaces the issue description or the comment with an erasure notice, through the write guard', function (): void {
    $tracker = Heckler::fakeTracker([TrackerCapability::RedactsContent]);
    $ada = reportsToForget($tracker);

    // The sync queue runs the jobs after commit.
    forget($ada['morph']);

    expect(array_map(fn (array $redaction): array => [$redaction['key'], $redaction['commentId']], $tracker->redactions()))
        ->toBe([['FAKE-1', null], ['FAKE-2', '10001']]);

    foreach ($tracker->redactions() as $redaction) {
        expect($redaction['notice'])->toBeInstanceOf(IssueBody::class)
            ->and($redaction['notice']->toPlainText())->toContain(RedactTrackerCopyJob::NOTICE);
    }
});

it('waits as long as the tracker asks when it is rate limited', function (): void {
    $tracker = Heckler::fakeTracker([TrackerCapability::RedactsContent]);
    $tracker->seed('FAKE-1');
    $tracker->rateLimitNext(45);

    $job = (new RedactTrackerCopyJob('fake', 'FAKE-1'))->withFakeQueueInteractions();
    $job->handle(app(TrackerManager::class));

    $job->assertReleased(45);
    expect($tracker->redactions())->toBe([]);
});

it('does nothing when the driver can no longer redact', function (): void {
    $tracker = Heckler::fakeTracker();
    $tracker->seed('FAKE-1');

    (new RedactTrackerCopyJob('fake', 'FAKE-1'))->handle(app(TrackerManager::class));

    expect($tracker->redactions())->toBe([]);
});

it('carries no report text in the job payload', function (): void {
    $payload = serialize(new RedactTrackerCopyJob('fake', 'FAKE-2', '10001'));

    expect($payload)->toContain('FAKE-2')->toContain('10001')
        ->not->toContain('export button');
});
