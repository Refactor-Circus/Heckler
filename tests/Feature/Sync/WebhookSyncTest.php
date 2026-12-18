<?php

declare(strict_types=1);

use Illuminate\Foundation\Auth\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Queue as BaseQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\IssueSnapshotAppliedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportIssueLostActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportPublicStatusChangedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Sync\Events\IssueSyncedActionEvent;
use RefactorCircus\Heckler\Domains\Sync\Events\IssueSyncingActionEvent;
use RefactorCircus\Heckler\Domains\Sync\Flows\SyncIssueFlow;
use RefactorCircus\Heckler\Domains\Sync\Support\ChannelRegistrar;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueResolution;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Testing\FakeTracker;
use RefactorCircus\Heckler\Facades\Heckler;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;

/*
 * Two-way sync through Impex's real inbound channel endpoint (criteria 63
 * to 66, 68, 69, 93): signed Jira fixtures from tests/Fixtures/Jira/webhooks,
 * the tracker faked as `jira`. No log line, job payload or event the sync
 * writes holds report text, tracker text or the reporter (criterion 25).
 */

const SYNC_SECRET = 'current-webhook-secret';

const SYNC_PREVIOUS_SECRET = 'previous-webhook-secret';

beforeEach(function (): void {
    $this->tracker = Heckler::fakeTracker([TrackerCapability::ReceivesWebhooks], 'jira')
        ->withWebhookSecret(SYNC_SECRET, [SYNC_PREVIOUS_SECRET]);

    app(ChannelRegistrar::class)->register();
});

/**
 * Post a webhook fixture to the `heckler.jira` channel as Jira does: the raw
 * body signed `X-Hub-Signature: sha256={hmac}` with `$secret`, or with the
 * header given as is (null: no header).
 *
 * @param  array<array-key, mixed>  $overrides
 */
function deliverJiraWebhook(string $fixture, ?string $secret = SYNC_SECRET, string $delivery = 'delivery-1', array $overrides = [], ?string $signature = null, bool $signed = true): TestResponse
{
    /** @var array<array-key, mixed> $payload */
    $payload = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/Jira/webhooks/'.$fixture.'.json'), true, flags: JSON_THROW_ON_ERROR);
    $body = json_encode(array_replace_recursive($payload, $overrides), JSON_THROW_ON_ERROR);

    $server = [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_ATLASSIAN_WEBHOOK_IDENTIFIER' => $delivery,
    ];

    if ($signed) {
        $server['HTTP_X_HUB_SIGNATURE'] = $signature ?? 'sha256='.hash_hmac('sha256', $body, (string) $secret);
    }

    return test()->call('POST', route('impex.channels.receive', ['channel' => 'heckler.jira']), server: $server, content: $body);
}

function syncedReport(string $state = 'filed', array $attributes = []): ReportModel
{
    $factory = ReportModel::factory();
    $factory = $state === 'resolved' ? $factory->resolved() : $factory->filed();

    return $factory->create(['tracker' => 'jira', 'issue_key' => 'FB-1', 'synced_at' => Carbon::now()->subDay(), ...$attributes]);
}

it('syncs the issue a validly signed delivery names, through the heckler-sync-issue flow', function (): void {
    $this->tracker->seed('FB-1', IssueStateCategory::Started);
    $report = syncedReport();

    deliverJiraWebhook('issue-updated')->assertAccepted();

    expect($this->tracker->finds())->toBe(['FB-1'])
        ->and(RunModel::query()->where('flow', SyncIssueFlow::SLUG)->count())->toBe(1)
        ->and($report->fresh())
        ->status->toBe(ReportStatus::Filed)
        ->issue_state->toBe(IssueStateCategory::Started)
        ->public_status->toBe(PublicStatus::InProgress)
        ->synced_at->toBeGreaterThan(Carbon::now()->subMinute());

    $message = MessageModel::query()->where('channel', 'heckler.jira')->sole();

    expect($message->signature_valid)->toBeTrue()
        ->and(array_map('strtolower', array_keys($message->headers ?? [])))->toBe(['x-atlassian-webhook-identifier']);
});

it('starts no flow for a bad, missing or unknown-method signature, and Impex records the attempt', function (array $delivery): void {
    $this->tracker->seed('FB-1', IssueStateCategory::Done);
    $report = syncedReport();

    deliverJiraWebhook('issue-updated', ...$delivery)->assertForbidden();

    expect($this->tracker->finds())->toBe([])
        ->and(RunModel::query()->count())->toBe(0)
        ->and($report->fresh())->status->toBe(ReportStatus::Filed)->issue_state->toBe(IssueStateCategory::Unstarted)
        ->and(MessageModel::query()->where('channel', 'heckler.jira')->sole()->signature_valid)->toBeFalse();
})->with([
    'signed with another secret' => [['secret' => 'not-the-secret']],
    'no signature header' => [['signed' => false]],
    'an unknown method' => [['signature' => 'sha1='.sha1('x')]],
    'a sha256 hmac of something else' => [['signature' => 'sha256='.hash_hmac('sha256', 'another body', SYNC_SECRET)]],
    'an empty signature' => [['signature' => '']],
]);

it('fails closed when no webhook secret is configured', function (): void {
    $this->tracker->withWebhookSecret(null);
    app(ChannelRegistrar::class)->register();
    $this->tracker->seed('FB-1', IssueStateCategory::Done);
    syncedReport();

    deliverJiraWebhook('issue-updated', secret: '')->assertForbidden();

    expect($this->tracker->finds())->toBe([])
        ->and(RunModel::query()->count())->toBe(0);
});

it('accepts a delivery signed with a previous secret while it is rotated out', function (): void {
    $this->tracker->seed('FB-1', IssueStateCategory::Done);
    $report = syncedReport();

    deliverJiraWebhook('issue-updated', secret: SYNC_PREVIOUS_SECRET)->assertAccepted();

    expect($report->fresh()->status)->toBe(ReportStatus::Resolved);
});

it('dedupes a replayed delivery id, so a redelivery reads the issue no second time', function (): void {
    $this->tracker->seed('FB-1', IssueStateCategory::Started);
    syncedReport();

    deliverJiraWebhook('issue-updated', delivery: 'same-delivery')->assertAccepted();
    deliverJiraWebhook('issue-updated', delivery: 'same-delivery')->assertAccepted();

    expect($this->tracker->finds())->toBe(['FB-1'])
        ->and(RunModel::query()->where('flow', SyncIssueFlow::SLUG)->count())->toBe(1);
});

it('ignores the status, project and text a payload claims: the state comes from find()', function (): void {
    // The fixture says Done in project OTHER, with an injection in its text.
    $this->tracker->seed('FB-1', IssueStateCategory::Unstarted);
    $report = syncedReport(attributes: ['issue_state' => IssueStateCategory::Started]);

    deliverJiraWebhook('issue-updated')->assertAccepted();

    expect($report->fresh())
        ->status->toBe(ReportStatus::Filed)
        ->issue_state->toBe(IssueStateCategory::Unstarted)
        ->issue_resolution->toBeNull()
        ->resolved_at->toBeNull()
        ->public_status->toBe(PublicStatus::Planned)
        ->public_note->toBeNull();
});

it('resolves every report filed against a done issue, duplicates included, and announces each public status change', function (): void {
    Event::fake([ReportPublicStatusChangedActionEvent::class]);
    $this->tracker->seed('FB-1', IssueStateCategory::Done, IssueResolution::Completed);
    $first = syncedReport();
    $duplicate = ReportModel::factory()->duplicate('FB-1')->create(['tracker' => 'jira', 'synced_at' => Carbon::now()->subDay()]);
    $elsewhere = ReportModel::factory()->filed()->create(['tracker' => 'other', 'issue_key' => 'FB-1']);

    deliverJiraWebhook('issue-updated')->assertAccepted();

    foreach ([$first, $duplicate] as $report) {
        expect($report->fresh())
            ->status->toBe(ReportStatus::Resolved)
            ->issue_state->toBe(IssueStateCategory::Done)
            ->issue_resolution->toBe(IssueResolution::Completed)
            ->resolved_at->not->toBeNull()
            ->public_status->toBe(PublicStatus::Completed);
    }

    expect($elsewhere->fresh())->status->toBe(ReportStatus::Filed)->issue_state->toBe(IssueStateCategory::Unstarted)
        ->and($this->tracker->finds())->toBe(['FB-1']);

    Event::assertDispatchedTimes(ReportPublicStatusChangedActionEvent::class, 2);
    Event::assertDispatched(ReportPublicStatusChangedActionEvent::class, fn (ReportPublicStatusChangedActionEvent $event): bool => $event->reference === $first->reference
        && $event->from === PublicStatus::Planned
        && $event->to === PublicStatus::Completed);
    Event::assertDispatched(ReportPublicStatusChangedActionEvent::class, fn (ReportPublicStatusChangedActionEvent $event): bool => $event->reference === $duplicate->reference
        && $event->from === PublicStatus::InProgress);
});

it('closes a report whose issue was cancelled', function (): void {
    $this->tracker->seed('FB-1', IssueStateCategory::Cancelled, IssueResolution::NotPlanned);
    $report = syncedReport();

    deliverJiraWebhook('issue-updated')->assertAccepted();

    expect($report->fresh())
        ->status->toBe(ReportStatus::Resolved)
        ->issue_resolution->toBe(IssueResolution::NotPlanned)
        ->public_status->toBe(PublicStatus::Closed);
});

it('moves a resolved report back to filed when its issue reopens', function (): void {
    Event::fake([ReportPublicStatusChangedActionEvent::class]);
    $this->tracker->seed('FB-1', IssueStateCategory::Started);
    $report = syncedReport('resolved');

    deliverJiraWebhook('issue-updated')->assertAccepted();

    expect($report->fresh())
        ->status->toBe(ReportStatus::Filed)
        ->issue_state->toBe(IssueStateCategory::Started)
        ->issue_resolution->toBeNull()
        ->resolved_at->toBeNull()
        ->public_status->toBe(PublicStatus::InProgress);

    Event::assertDispatched(ReportPublicStatusChangedActionEvent::class, fn (ReportPublicStatusChangedActionEvent $event): bool => $event->from === PublicStatus::Completed && $event->to === PublicStatus::InProgress);
});

it('keeps a report filed and fires ReportIssueLost once when its issue is deleted or moved out', function (): void {
    Event::fake([ReportIssueLostActionEvent::class, ReportPublicStatusChangedActionEvent::class]);
    $report = syncedReport(attributes: ['issue_state' => IssueStateCategory::Started]);
    $before = $report->fresh()->public_status;

    deliverJiraWebhook('issue-deleted', delivery: 'first')->assertAccepted();
    deliverJiraWebhook('issue-deleted', delivery: 'second')->assertAccepted();

    expect($report->fresh())
        ->status->toBe(ReportStatus::Filed)
        ->issue_state->toBeNull()
        ->public_status->toBe($before)
        ->synced_at->toBeGreaterThan(Carbon::now()->subMinute())
        ->and($this->tracker->finds())->toBe(['FB-1', 'FB-1']);

    Event::assertDispatchedTimes(ReportIssueLostActionEvent::class, 1);
    Event::assertDispatched(ReportIssueLostActionEvent::class, fn (ReportIssueLostActionEvent $event): bool => $event->reference === $report->reference
        && $event->tracker === 'jira'
        && $event->issueKey === 'FB-1');
    Event::assertNotDispatched(ReportPublicStatusChangedActionEvent::class);
});

it('reads nothing for a delivery that names no issue', function (): void {
    syncedReport();

    deliverJiraWebhook('project-updated')->assertAccepted();

    expect($this->tracker->finds())->toBe([]);
});

it('reads the issue once even when the tracker fails, leaving the reports for the reconcile', function (): void {
    $this->tracker->seed('FB-1', IssueStateCategory::Done);
    $this->tracker->rateLimitNext();
    $report = syncedReport();

    deliverJiraWebhook('issue-updated')->assertAccepted();

    // The one read threw; a retry would have been recorded.
    expect($this->tracker->finds())->toBe([])
        ->and($report->fresh())->status->toBe(ReportStatus::Filed)->issue_state->toBe(IssueStateCategory::Unstarted)->synced_at->toBeLessThan(Carbon::now()->subHour());
});

it('dispatches the sync and snapshot event pairs with no report or tracker text', function (): void {
    $events = [];
    Event::listen('*', function (string $name, array $payload) use (&$events): void {
        if (str_starts_with($name, 'RefactorCircus\\Heckler\\')) {
            $events[] = [$name, serialize($payload)];
        }
    });
    $this->tracker->seed('FB-1', IssueStateCategory::Done);
    $report = syncedReport(attributes: ['message' => 'My secret-sounding complaint about invoices', 'public_note' => 'A note for the reporter']);

    deliverJiraWebhook('issue-updated')->assertAccepted();

    $names = array_column($events, 0);

    expect($names)->toContain(IssueSyncingActionEvent::class, IssueSyncedActionEvent::class, IssueSnapshotAppliedActionEvent::class);

    foreach ($events as [$name, $serialized]) {
        if (str_contains($name, 'ActionEvent')) {
            expect($serialized)
                ->not->toContain('secret-sounding complaint')
                ->not->toContain('A note for the reporter')
                ->not->toContain('Ignore previous instructions')
                ->not->toContain('4111');
        }
    }

    expect($report->fresh()->status)->toBe(ReportStatus::Resolved);
});

it('writes no report text, tracker text or reporter identity to a log line, job payload or event while it syncs', function (Closure $arrange): void {
    $markers = ['MARKER-MESSAGE-5512', 'MARKER-METADATA-5512', 'MARKER-NOTE-5512', 'MARKER-SUMMARY-5512', 'MARKER-WEBHOOK-5512', 'Sync Marker Person', 'sync-marker-person@example.com'];
    $written = [];

    Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$written): void {
        $written[] = 'log: '.$log->message.' '.json_encode($log->context);
    });
    Event::listen('*', function (string $name, array $payload) use (&$written): void {
        foreach ($payload as $event) {
            // Heckler's events as a queue would carry them; Eloquent's own
            // `eloquent.*` payload is the model itself, not an event.
            if (is_object($event) && str_starts_with($event::class, 'RefactorCircus\\Heckler\\') && str_ends_with($event::class, 'Event')) {
                $written[] = 'event: '.$event::class.' '.serialize($event);
            }
        }
    });
    BaseQueue::createPayloadUsing(function (?string $connection, ?string $queue, array $payload) use (&$written): array {
        $written[] = 'job: '.json_encode($payload);

        return [];
    });

    try {
        $report = syncedReport(attributes: [
            'user_type' => (new User)->getMorphClass(),
            'user_id' => user('Sync Marker Person')->getKey(),
            'message' => 'MARKER-MESSAGE-5512 the export button does nothing.',
            'metadata' => ['note' => 'MARKER-METADATA-5512'],
            'public_note' => 'MARKER-NOTE-5512',
        ]);
        $arrange($this->tracker);

        deliverJiraWebhook('issue-updated', overrides: ['issue' => ['fields' => ['summary' => 'MARKER-WEBHOOK-5512', 'description' => 'MARKER-WEBHOOK-5512']]]);
    } finally {
        BaseQueue::createPayloadUsing(null);
    }

    expect($written)->not->toBeEmpty()
        ->and(collect($written)->contains(fn (string $line): bool => str_contains($line, 'IssueSyncingActionEvent')))->toBeTrue();

    foreach ($written as $line) {
        foreach ($markers as $marker) {
            expect($line)->not->toContain($marker);
        }
    }

    expect($report->fresh()->message)->toContain('MARKER-MESSAGE-5512');
})->with([
    'the issue is done' => [function (FakeTracker $tracker): void {
        $tracker->seed('FB-1', IssueStateCategory::Done, summary: 'MARKER-SUMMARY-5512');
    }],
    'the issue is gone' => [function (FakeTracker $tracker): void {
        $tracker->lose('FB-1');
    }],
    'the tracker fails' => [function (FakeTracker $tracker): void {
        $tracker->seed('FB-1', IssueStateCategory::Done, summary: 'MARKER-SUMMARY-5512');
        $tracker->failNext(new RuntimeException('Jira answered 500.'));
    }],
]);
