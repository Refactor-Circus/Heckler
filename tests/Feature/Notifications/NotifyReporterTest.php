<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use RefactorCircus\Heckler\Domains\Report\Actions\DismissReportAction;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Events\ReportPublicStatusChangedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Notifications\ReportStatusChangedNotification;
use RefactorCircus\Heckler\Domains\Sync\Actions\SyncIssueAction;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Facades\Heckler;
use Workbench\App\Models\User as NotifiableUser;

/*
 * Telling reporters about their report (criteria 77, 78, 79): only with
 * consent, only for the configured statuses, once per status, never with
 * tracker fields, and not when the host sends its own message.
 */

beforeEach(function (): void {
    Notification::fake();
});

function notifiableReporter(string $name = 'Ada Lovelace'): NotifiableUser
{
    return NotifiableUser::forceCreate(['name' => $name, 'email' => str($name)->slug().'@example.com', 'password' => 'secret']);
}

/**
 * A filed report of a reporter who agreed to be contacted.
 *
 * @param  array<string, mixed>  $attributes
 */
function consentedReport(NotifiableUser $reporter, array $attributes = []): ReportModel
{
    return ReportModel::factory()->filed()->consented()->by($reporter)->create($attributes);
}

function statusChanged(ReportModel $report, PublicStatus $to, PublicStatus $from = PublicStatus::UnderReview): void
{
    ReportPublicStatusChangedActionEvent::dispatch($report->reference, $from, $to);
}

it('tells a consenting reporter about a new public status, queued, on the configured channels', function (): void {
    $reporter = notifiableReporter();
    $report = consentedReport($reporter);

    statusChanged($report, PublicStatus::Planned);

    Notification::assertSentTo($reporter, ReportStatusChangedNotification::class, fn (ReportStatusChangedNotification $notification, array $channels): bool => $notification->report->is($report)
        && $notification->status === PublicStatus::Planned
        && $channels === ['mail', 'database']);

    expect(new ReportStatusChangedNotification($report, PublicStatus::Planned))->toBeInstanceOf(ShouldQueue::class)
        ->and($report->fresh()->notified_statuses)->toBe(['planned']);
});

it('sends on the channels in notifications.channels', function (): void {
    config(['heckler.notifications.channels' => ['database']]);
    $reporter = notifiableReporter();

    statusChanged(consentedReport($reporter), PublicStatus::Completed);

    Notification::assertSentTo($reporter, ReportStatusChangedNotification::class, fn (ReportStatusChangedNotification $notification, array $channels): bool => $channels === ['database']);
});

it('tells the reporter nothing without consent', function (): void {
    $reporter = notifiableReporter();
    $report = ReportModel::factory()->filed()->by($reporter)->create();

    statusChanged($report, PublicStatus::Planned);

    Notification::assertNothingSent();
    expect($report->fresh()->notified_statuses)->toBeNull();
});

it('tells the reporter nothing while notifications are off', function (): void {
    config(['heckler.notifications.enabled' => false]);
    $reporter = notifiableReporter();

    statusChanged(consentedReport($reporter), PublicStatus::Planned);

    Notification::assertNothingSent();
});

it('notifies only for the statuses in notifications.on', function (PublicStatus $status, bool $notifies): void {
    $reporter = notifiableReporter();

    statusChanged(consentedReport($reporter), $status, PublicStatus::Received);

    $notifies
        ? Notification::assertSentTo($reporter, ReportStatusChangedNotification::class)
        : Notification::assertNothingSent();
})->with([
    'received' => [PublicStatus::Received, false],
    'under_review' => [PublicStatus::UnderReview, false],
    'planned' => [PublicStatus::Planned, true],
    'in_progress' => [PublicStatus::InProgress, true],
    'completed' => [PublicStatus::Completed, true],
    'closed' => [PublicStatus::Closed, true],
]);

it('follows a host\'s notifications.on', function (): void {
    config(['heckler.notifications.on' => ['completed']]);
    $reporter = notifiableReporter();
    $report = consentedReport($reporter);

    statusChanged($report, PublicStatus::InProgress);
    Notification::assertNothingSent();

    statusChanged($report, PublicStatus::Completed, PublicStatus::InProgress);
    Notification::assertSentToTimes($reporter, ReportStatusChangedNotification::class, 1);
});

it('tells a report about each status once', function (): void {
    $reporter = notifiableReporter();
    $report = consentedReport($reporter);

    statusChanged($report, PublicStatus::InProgress);
    statusChanged($report, PublicStatus::InProgress, PublicStatus::Planned);
    statusChanged($report, PublicStatus::Completed, PublicStatus::InProgress);
    // A reopen and a second completion are not news twice.
    statusChanged($report, PublicStatus::InProgress, PublicStatus::Completed);
    statusChanged($report, PublicStatus::Completed, PublicStatus::InProgress);

    Notification::assertSentToTimes($reporter, ReportStatusChangedNotification::class, 2);
    expect($report->fresh()->notified_statuses)->toBe(['in_progress', 'completed']);
});

it('tells no one when the reporter is gone or cannot be notified', function (): void {
    $gone = notifiableReporter();
    $goneReport = consentedReport($gone);
    $gone->delete();
    $plain = user('Grace Hopper');
    $plainReport = ReportModel::factory()->filed()->consented()->by($plain)->create();

    statusChanged($goneReport, PublicStatus::Planned);
    statusChanged($plainReport, PublicStatus::Planned);

    Notification::assertNothingSent();
});

it('carries the reference, type, the start of the message, the status, the public note and the host link, and nothing from the tracker', function (): void {
    Heckler::reportUrlUsing(fn (ReportModel $report): string => "https://app.example.com/feedback/{$report->reference}");
    $reporter = notifiableReporter();
    $message = str_repeat('The export button does nothing on the orders page. ', 6);
    $report = consentedReport($reporter, [
        'type' => 'idea',
        'message' => $message,
        'public_note' => 'We are on it.',
        'issue_key' => 'FAKE-77',
        'issue_url' => 'https://tracker.example.com/browse/FAKE-77',
        'reasoning' => 'Triage thinks this is the reporting module.',
        'summary' => 'Orders export broken',
    ]);

    $content = (new ReportStatusChangedNotification($report, PublicStatus::InProgress))->toArray($reporter);

    expect($content)->toBe([
        'reference' => $report->reference,
        'type' => 'idea',
        'type_label' => config('heckler.types.idea.label'),
        'excerpt' => rtrim(mb_substr(trim($message), 0, ReportStatusChangedNotification::EXCERPT_LENGTH)).'...',
        'status' => 'in_progress',
        'status_label' => 'In progress',
        'public_note' => 'We are on it.',
        'url' => "https://app.example.com/feedback/{$report->reference}",
    ]);

    $mail = (string) (new ReportStatusChangedNotification($report, PublicStatus::InProgress))->toMail($reporter)->render();

    foreach (['FAKE-77', 'tracker.example.com', 'reporting module', 'Orders export broken'] as $internal) {
        expect(json_encode($content))->not->toContain($internal)
            ->and($mail)->not->toContain($internal);
    }

    expect($mail)->toContain($report->reference)->toContain('We are on it.')->toContain('In progress');
});

it('notifies when a dismissal carries a public note, and not otherwise', function (): void {
    $reporter = notifiableReporter();
    $withNote = ReportModel::factory()->awaitingReview()->consented()->by($reporter)->create();
    $without = ReportModel::factory()->awaitingReview()->consented()->by($reporter)->create();

    app(DismissReportAction::class)->execute($without, 'Spam.');
    Notification::assertNothingSent();

    app(DismissReportAction::class)->execute($withNote, null, 'Thanks, but this is not something we plan to build.');

    Notification::assertSentToTimes($reporter, ReportStatusChangedNotification::class, 1);
    Notification::assertSentTo($reporter, ReportStatusChangedNotification::class, fn (ReportStatusChangedNotification $notification): bool => $notification->report->is($withNote)
        && $notification->status === PublicStatus::Closed);
});

it('notifies when the issue moves in the tracker', function (): void {
    $tracker = Heckler::fakeTracker();
    $tracker->seed('FAKE-5', IssueStateCategory::Unstarted);
    $reporter = notifiableReporter();
    $report = consentedReport($reporter, ['issue_key' => 'FAKE-5']);

    $tracker->transition('FAKE-5', IssueStateCategory::Started);
    app(SyncIssueAction::class)->execute($tracker->target(), 'FAKE-5');

    Notification::assertSentTo($reporter, ReportStatusChangedNotification::class, fn (ReportStatusChangedNotification $notification): bool => $notification->report->is($report)
        && $notification->status === PublicStatus::InProgress);
});

it('lets a host send its own message instead', function (): void {
    $calls = [];
    Heckler::notifyUsing(function (ReportModel $report, PublicStatus $from, PublicStatus $to) use (&$calls): bool {
        $calls[] = [$report->reference, $from, $to];

        return true;
    });
    $reporter = notifiableReporter();
    $report = consentedReport($reporter);

    statusChanged($report, PublicStatus::Planned);
    statusChanged($report, PublicStatus::Planned);

    Notification::assertNothingSent();
    expect($calls)->toBe([[$report->reference, PublicStatus::UnderReview, PublicStatus::Planned]]);
});

it('sends its own message when the host notifier declines', function (): void {
    Heckler::notifyUsing(fn (): bool => false);
    $reporter = notifiableReporter();

    statusChanged(consentedReport($reporter), PublicStatus::Planned);

    Notification::assertSentTo($reporter, ReportStatusChangedNotification::class);
});
