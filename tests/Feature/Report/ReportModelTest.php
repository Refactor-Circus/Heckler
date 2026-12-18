<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Enums\Flag;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Policies\ReportPolicy;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueResolution;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;
use RefactorCircus\Keystone\Testing\FakePermissions;

/*
 * The report model (criteria 5, 11, 32 and 83): its table and columns,
 * lifecycle events, factory states, SLA aging and policy, and the owner
 * path of the attachment policy.
 */

it('lives in the configured table', function (): void {
    $report = ReportModel::factory()->create();

    expect($report->getTable())->toBe(Tables::name('reports'))
        ->and($report->getTable())->toBe('heckler_reports')
        ->and($report->id)->toMatch('/^[0-9a-z]{26}$/');
});

it('has the columns of criterion 5 and never an IP address', function (): void {
    $columns = Schema::connection(Tables::connection())->getColumnListing(Tables::name('reports'));

    expect($columns)->toContain(
        'id', 'reference', 'idempotency_key', 'user_type', 'user_id', 'organization_type', 'organization_id',
        'type', 'suggested_type', 'sentiment', 'priority', 'flag', 'surface', 'server', 'page', 'user_agent', 'metadata',
        'message', 'redactions', 'contact_consent', 'contact_consent_at', 'status', 'attempts', 'last_error',
        'outcome', 'tracker', 'issue_id', 'issue_key', 'issue_url', 'related_key', 'issue_comment_id', 'issue_state', 'issue_resolution',
        'public_status', 'public_note', 'summary', 'reasoning', 'reviewed_by_type', 'reviewed_by_id', 'reviewed_at',
        'submitted_at', 'triaged_at', 'filed_at', 'resolved_at', 'synced_at', 'created_at', 'updated_at',
    )->and(array_filter($columns, fn (string $column): bool => str_contains($column, 'ip')))->toBe([]);
});

it('casts its enums, including the tracker states', function (): void {
    $report = ReportModel::factory()->resolved()->create()->fresh();

    expect($report?->status)->toBe(ReportStatus::Resolved)
        ->and($report?->public_status)->toBe(PublicStatus::Completed)
        ->and($report?->outcome)->toBe(TriageOutcome::New)
        ->and($report?->issue_state)->toBe(IssueStateCategory::Done)
        ->and($report?->issue_resolution)->toBe(IssueResolution::Completed)
        ->and($report?->contact_consent)->toBeFalse()
        ->and($report?->decision)->toBe(['outcome' => 'new', 'duplicate_of' => null, 'related_to' => null, 'by' => 'triage']);
});

it('is named by its reference in URLs', function (): void {
    $report = ReportModel::factory()->create();

    expect($report->getRouteKey())->toBe($report->reference)
        ->and($report->reference)->toStartWith('FR-')
        ->and((new ReportModel)->resolveRouteBinding($report->reference)?->id)->toBe($report->id);
});

it('fires an event for every lifecycle hook', function (): void {
    $hooks = [];
    Event::listen(ModelLifecycleEvent::class, function (ModelLifecycleEvent $event) use (&$hooks): void {
        $hooks[] = $event->hook();
    });

    $report = ReportModel::factory()->create();
    $report->update(['summary' => 'Changed']);
    ReportModel::query()->findOrFail($report->id)->replicate();
    $report->delete();

    expect(array_values(array_unique($hooks)))->toEqualCanonicalizing([
        'creating', 'created', 'saving', 'saved', 'updating', 'updated', 'retrieved', 'replicating', 'deleting', 'deleted',
    ]);
});

it('has the files sent with it', function (): void {
    $report = ReportModel::factory()->create();
    $attachment = AttachmentModel::factory()->create(['report_id' => $report->id]);
    AttachmentModel::factory()->create();

    expect($report->attachments->modelKeys())->toBe([$attachment->id])
        ->and($attachment->report?->is($report))->toBeTrue();
});

dataset('factory states', [
    'default' => ['bug', ReportStatus::Received, PublicStatus::Received, fn ($f) => $f],
    'idea' => ['idea', ReportStatus::Received, PublicStatus::Received, fn ($f) => $f->idea()],
    'awaitingReview' => ['bug', ReportStatus::AwaitingReview, PublicStatus::UnderReview, fn ($f) => $f->awaitingReview()],
    'flagged' => ['bug', ReportStatus::Flagged, PublicStatus::UnderReview, fn ($f) => $f->flagged()],
    'deferred' => ['bug', ReportStatus::Deferred, PublicStatus::UnderReview, fn ($f) => $f->deferred()],
    'failed' => ['bug', ReportStatus::Failed, PublicStatus::Received, fn ($f) => $f->failed()],
    'filed' => ['bug', ReportStatus::Filed, PublicStatus::Planned, fn ($f) => $f->filed()],
    'duplicate' => ['bug', ReportStatus::Filed, PublicStatus::InProgress, fn ($f) => $f->duplicate()],
    'resolved' => ['bug', ReportStatus::Resolved, PublicStatus::Completed, fn ($f) => $f->resolved()],
]);

it('builds each state of the factory', function (string $type, ReportStatus $status, PublicStatus $public, Closure $state): void {
    $report = $state(ReportModel::factory())->create()->fresh();

    expect($report->type)->toBe($type)
        ->and($report->status)->toBe($status)
        ->and($report->public_status)->toBe($public);
})->with('factory states');

it('marks flagged, duplicate and consented reports', function (): void {
    expect(ReportModel::factory()->flagged()->create()->flag)->toBe(Flag::Spam)
        ->and(ReportModel::factory()->duplicate('FAKE-7')->create())
        ->outcome->toBe(TriageOutcome::Duplicate)
        ->issue_key->toBe('FAKE-7')
        ->issue_comment_id->not->toBeNull()
        ->and(ReportModel::factory()->consented()->create())
        ->contact_consent->toBeTrue()
        ->contact_consent_at->not->toBeNull();
});

it('ages a report and makes it overdue past sla.review_hours while it awaits action', function (): void {
    config(['heckler.sla.review_hours' => 72]);

    $old = ReportModel::factory()->awaitingReview()->create(['submitted_at' => Carbon::now()->subHours(80)]);
    $young = ReportModel::factory()->awaitingReview()->create(['submitted_at' => Carbon::now()->subHours(10)]);
    $filed = ReportModel::factory()->filed()->create(['submitted_at' => Carbon::now()->subHours(200)]);

    expect($old->age_hours)->toBe(80)
        ->and($old->overdue)->toBeTrue()
        ->and($young->overdue)->toBeFalse()
        ->and($filed->overdue)->toBeFalse()
        ->and(ReportModel::query()->whereOverdue()->pluck('id')->all())->toBe([$old->id])
        ->and(ReportModel::query()->whereOverdue(false)->pluck('id')->sort()->values()->all())->toBe(collect([$young->id, $filed->id])->sort()->values()->all())
        ->and(ReportModel::query()->olderThanHours(48)->pluck('id')->sort()->values()->all())->toBe(collect([$old->id, $filed->id])->sort()->values()->all());
});

it('counts every waiting status towards the SLA', function (ReportStatus $status, bool $counts): void {
    $report = ReportModel::factory()->create(['status' => $status, 'submitted_at' => Carbon::now()->subHours(100)]);

    expect($report->overdue)->toBe($counts);
})->with([
    'received' => [ReportStatus::Received, true],
    'awaiting_review' => [ReportStatus::AwaitingReview, true],
    'flagged' => [ReportStatus::Flagged, true],
    'deferred' => [ReportStatus::Deferred, true],
    'failed' => [ReportStatus::Failed, true],
    'triaging' => [ReportStatus::Triaging, false],
    'filing' => [ReportStatus::Filing, false],
    'dismissed' => [ReportStatus::Dismissed, false],
]);

describe('policy', function (): void {
    it('is registered from heckler.policies', function (): void {
        expect(Gate::getPolicyFor(ReportModel::class))->toBeInstanceOf(ReportPolicy::class);
    });

    it('lets the owner and view-any holders read a report, and no one else', function (): void {
        $permissions = FakePermissions::install();
        $owner = member('Owner', $permissions);
        $stranger = member('Stranger', $permissions);
        $admin = admin('Admin', $permissions);
        $report = ReportModel::factory()->by($owner)->create();

        expect(Gate::forUser($owner)->allows('view', $report))->toBeTrue()
            ->and(Gate::forUser($admin)->allows('view', $report))->toBeTrue()
            ->and(Gate::forUser($stranger)->allows('view', $report))->toBeFalse()
            ->and(Gate::forUser($owner)->allows('viewAny', ReportModel::class))->toBeFalse()
            ->and(Gate::forUser($admin)->allows('viewAny', ReportModel::class))->toBeTrue();
    });

    it('needs submit to create and manage to approve, retry and dismiss', function (): void {
        $permissions = FakePermissions::install();
        $member = member('Member', $permissions);
        $nobody = user('Nobody');
        $admin = admin('Admin', $permissions);
        $report = ReportModel::factory()->by($member)->create();

        expect(Gate::forUser($member)->allows('create', ReportModel::class))->toBeTrue()
            ->and(Gate::forUser($nobody)->allows('create', ReportModel::class))->toBeFalse();

        foreach (['approve', 'retry', 'dismiss'] as $ability) {
            expect(Gate::forUser($admin)->allows($ability, $report))->toBeTrue()
                ->and(Gate::forUser($member)->allows($ability, $report))->toBeFalse();
        }
    });

    it('lets only the owner change consent, even an admin may not', function (): void {
        $permissions = FakePermissions::install();
        $owner = member('Owner', $permissions);
        $admin = admin('Admin', $permissions);
        $report = ReportModel::factory()->by($owner)->create();

        expect(Gate::forUser($owner)->allows('updateConsent', $report))->toBeTrue()
            ->and(Gate::forUser($admin)->allows('updateConsent', $report))->toBeFalse();
    });

    it('lets every signed-in user pass with authorization off, but keeps consent the owner\'s', function (): void {
        config(['heckler.authorization.enabled' => false]);
        FakePermissions::install();
        $owner = user('Owner');
        $stranger = user('Stranger');
        $report = ReportModel::factory()->by($owner)->create();

        foreach (['view', 'approve', 'retry', 'dismiss'] as $ability) {
            expect(Gate::forUser($stranger)->allows($ability, $report))->toBeTrue();
        }

        expect(Gate::forUser($stranger)->allows('create', ReportModel::class))->toBeTrue()
            ->and(Gate::forUser($stranger)->allows('updateConsent', $report))->toBeFalse()
            ->and(Gate::forUser($owner)->allows('updateConsent', $report))->toBeTrue();
    });
});

describe('attachment policy', function (): void {
    it('serves the owner their own clean file only', function (): void {
        $permissions = FakePermissions::install();
        $owner = member('Owner', $permissions);
        $stranger = member('Stranger', $permissions);
        $report = ReportModel::factory()->by($owner)->create();
        $clean = AttachmentModel::factory()->clean()->create(['report_id' => $report->id]);
        $pending = AttachmentModel::factory()->create(['report_id' => $report->id]);
        $unscanned = AttachmentModel::factory()->create(['report_id' => $report->id, 'scan_status' => 'unscanned']);
        $infected = AttachmentModel::factory()->infected()->create(['report_id' => $report->id]);

        expect(Gate::forUser($owner)->allows('view', $clean))->toBeTrue()
            ->and(Gate::forUser($owner)->allows('view', $pending))->toBeFalse()
            ->and(Gate::forUser($owner)->allows('view', $unscanned))->toBeFalse()
            ->and(Gate::forUser($owner)->allows('view', $infected))->toBeFalse()
            ->and(Gate::forUser($stranger)->allows('view', $clean))->toBeFalse();
    });

    it('serves view-any holders every file but an infected one', function (): void {
        $admin = admin();
        $report = ReportModel::factory()->create();

        expect(Gate::forUser($admin)->allows('view', AttachmentModel::factory()->create(['report_id' => $report->id])))->toBeTrue()
            ->and(Gate::forUser($admin)->allows('view', AttachmentModel::factory()->infected()->create(['report_id' => $report->id])))->toBeFalse();
    });

    it('never serves an infected file, even with authorization off', function (): void {
        config(['heckler.authorization.enabled' => false]);
        $report = ReportModel::factory()->create();

        expect(Gate::forUser(user())->allows('view', AttachmentModel::factory()->infected()->create(['report_id' => $report->id])))->toBeFalse()
            ->and(Gate::forUser(user('Other'))->allows('view', AttachmentModel::factory()->create(['report_id' => $report->id])))->toBeTrue();
    });
});
