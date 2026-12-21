<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Facades\Heckler;
use RefactorCircus\Keystone\Testing\FakePermissions;

/*
 * The JSON API (criteria 15, 26-30, 93): every route by name, who may call
 * it, what each caller sees, and the guards answering 422.
 */

uses(RebootsWithConfig::class);

beforeEach(function (): void {
    $this->pipeline = fakePipeline();
});

/**
 * Fields the sender sees, and only those (criterion 28).
 *
 * @var list<string>
 */
const OWNER_FIELDS = ['reference', 'type', 'message', 'page', 'public_status', 'public_note', 'submitted_at', 'contact_consent', 'attachments'];

it('refuses guests with 401 on every route', function (string $route, string $method): void {
    $report = ReportModel::factory()->create();

    $this->json($method, route($route, ['report' => $report->reference]))->assertUnauthorized();
})->with([
    ['heckler.reports.index', 'GET'],
    ['heckler.reports.store', 'POST'],
    ['heckler.reports.show', 'GET'],
    ['heckler.reports.consent', 'PATCH'],
    ['heckler.reports.approve', 'POST'],
    ['heckler.reports.retry', 'POST'],
    ['heckler.reports.dismiss', 'POST'],
]);

it('stores a member\'s feedback and answers 201 with what they may see', function (): void {
    $member = member();

    $response = $this->actingAs($member)->postJson(route('heckler.reports.store'), [
        'message' => 'The export button does nothing on the orders page.',
        'type' => 'bug',
        'contact_consent' => true,
        'page' => 'https://app.example.com/orders?token=secret#top',
    ])->assertCreated();

    $report = ReportModel::query()->sole();

    expect($response->json('data'))->toHaveKeys(OWNER_FIELDS)
        ->and(array_keys($response->json('data')))->toEqualCanonicalizing(OWNER_FIELDS)
        ->and($response->json('data.reference'))->toBe($report->reference)
        ->and($response->json('data.public_status'))->toBe('received')
        ->and($response->json('data.contact_consent'))->toBeTrue()
        ->and($response->json('data.page'))->toBe('https://app.example.com/orders')
        ->and($response->getContent())->not->toContain($report->id)->not->toContain($report->idempotency_key)
        ->and($report->isOwnedBy($member))->toBeTrue()
        ->and($report->surface)->toBe('api')
        ->and($this->pipeline->triage)->toBe([$report->reference]);
});

it('refuses a user without the submit ability', function (): void {
    FakePermissions::install();

    $this->actingAs(user())->postJson(route('heckler.reports.store'), ['message' => 'The export button does nothing.'])->assertForbidden();
});

it('refuses with 403 and says so while feedback cannot be sent', function (Closure $close): void {
    $close();

    $this->actingAs(member())->postJson(route('heckler.reports.store'), ['message' => 'The export button does nothing.'])
        ->assertForbidden()
        ->assertJson(['message' => 'Sending feedback is turned off right now.']);

    expect(ReportModel::query()->count())->toBe(0);
})->with([
    'submissions off' => fn () => config(['heckler.submissions.enabled' => false]),
    'feedback switch off' => fn () => Heckler::gateUsing(fn (string $switch): bool => $switch !== 'feedback'),
    'submit switch off' => fn () => Heckler::gateUsing(fn (string $switch): bool => $switch !== 'submit'),
]);

it('still accepts feedback with filing off', function (): void {
    config(['heckler.filing.enabled' => false]);
    Heckler::gateUsing(fn (string $switch): bool => $switch !== 'filing');

    $this->actingAs(member())->postJson(route('heckler.reports.store'), ['message' => 'The export button does nothing.'])->assertCreated();
});

it('answers the abuse guards with 422 on the field at fault', function (array $config, Closure $before, string $message): void {
    config($config);
    $member = member();
    $before($member);

    $this->actingAs($member)->postJson(route('heckler.reports.store'), ['message' => $message])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('message');
})->with([
    'links' => [['heckler.submissions.max_links' => 1], fn () => null, 'See https://a.example and https://b.example please.'],
    'repeat' => [[], fn ($member) => ReportModel::factory()->by($member)->create(), 'The export button does nothing when I click it on the orders page.'],
    'per-user rate' => [['heckler.rate_limit.per_user' => ['max' => 1, 'decay_seconds' => 3600]], fn ($member) => test()->actingAs($member)->postJson(route('heckler.reports.store'), ['message' => 'A first and different report.'])->assertCreated(), 'A second report, also different.'],
]);

it('rejects invalid input with 422', function (array $input, string $field): void {
    $this->actingAs(member())->postJson(route('heckler.reports.store'), $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'no message' => [[], 'message'],
    'too short' => [['message' => 'short'], 'message'],
    'unknown type' => [['message' => 'The export button does nothing.', 'type' => 'rant'], 'type'],
    'attachments while off' => [['message' => 'The export button does nothing.', 'attachments' => ['x']], 'attachments'],
]);

it('limits submits at the edge with 429 and Retry-After, per user', function (): void {
    config(['heckler.routes.submit_limiter' => '2,1', 'heckler.rate_limit.per_user' => ['max' => 100, 'decay_seconds' => 3600]]);
    $member = member();

    foreach (['The first report about exports.', 'The second report about imports.'] as $message) {
        $this->actingAs($member)->postJson(route('heckler.reports.store'), ['message' => $message])->assertCreated();
    }

    $this->actingAs($member)->postJson(route('heckler.reports.store'), ['message' => 'The third report about prints.'])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');

    // Another user has their own allowance.
    $this->actingAs(member('Alan Turing'))->postJson(route('heckler.reports.store'), ['message' => 'Another user\'s report.'])->assertCreated();
});

it('lists the caller\'s own reports by default, with the sender\'s fields', function (): void {
    $member = member();
    $own = ReportModel::factory()->by($member)->create();
    ReportModel::factory()->by(user('Somebody Else'))->create();

    $response = $this->actingAs($member)->getJson(route('heckler.reports.index'))->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.reference'))->toBe($own->reference)
        ->and(array_keys($response->json('data.0')))->toEqualCanonicalizing(OWNER_FIELDS);
});

it('lists every report only with view-any and all', function (): void {
    $member = member();
    ReportModel::factory()->count(2)->create();

    $this->actingAs($member)->getJson(route('heckler.reports.index', ['all' => 1]))->assertForbidden();
    $this->actingAs($member)->getJson(route('heckler.reports.index', ['status' => 'received']))->assertForbidden();

    $response = $this->actingAs(admin('Admin'))->getJson(route('heckler.reports.index', ['all' => 1]))->assertOk();

    expect($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0'))->toHaveKeys(['status', 'reporter', 'age_hours', 'overdue', 'issue_key'])
        ->and($response->json('data.0'))->not->toHaveKeys(['id', 'idempotency_key']);
});

it('filters the inbox', function (array $filter, Closure $matching): void {
    $matching = $matching();
    ReportModel::factory()->create(['submitted_at' => Carbon::now()]);

    $response = $this->actingAs(admin('Admin'))->getJson(route('heckler.reports.index', ['all' => 1, ...$filter]))->assertOk();

    expect(array_column($response->json('data'), 'reference'))->toBe([$matching->reference]);
})->with([
    'status' => [['status' => 'flagged'], fn () => ReportModel::factory()->flagged()->create()],
    'public status' => [['public_status' => 'closed'], fn () => ReportModel::factory()->create(['status' => ReportStatus::Dismissed])],
    'type' => [['type' => 'idea'], fn () => ReportModel::factory()->idea()->create()],
    'tracker and issue key' => [['tracker' => 'fake', 'issue_key' => 'FAKE-9'], fn () => ReportModel::factory()->filed()->create(['tracker' => 'fake', 'issue_key' => 'FAKE-9'])],
    'older than hours' => [['older_than_hours' => 24], fn () => ReportModel::factory()->create(['submitted_at' => Carbon::now()->subDays(2)])],
    'overdue' => [['overdue' => 1], fn () => ReportModel::factory()->awaitingReview()->create(['submitted_at' => Carbon::now()->subHours(73)])],
]);

it('flags overdue reports past the review SLA', function (): void {
    config(['heckler.sla.review_hours' => 10]);
    $late = ReportModel::factory()->awaitingReview()->create(['submitted_at' => Carbon::now()->subHours(11)]);
    $fresh = ReportModel::factory()->awaitingReview()->create(['submitted_at' => Carbon::now()->subHours(9)]);
    $filed = ReportModel::factory()->filed()->create(['submitted_at' => Carbon::now()->subHours(50)]);

    $admin = admin('Admin');

    expect($this->actingAs($admin)->getJson(route('heckler.reports.show', $late->reference))->json('data'))
        ->overdue->toBeTrue()->age_hours->toBe(11)
        ->and($this->actingAs($admin)->getJson(route('heckler.reports.show', $fresh->reference))->json('data.overdue'))->toBeFalse()
        ->and($this->actingAs($admin)->getJson(route('heckler.reports.show', $filed->reference))->json('data.overdue'))->toBeFalse();

    $listed = $this->actingAs($admin)->getJson(route('heckler.reports.index', ['all' => 1, 'overdue' => 0]))->json('data');

    expect(array_column($listed, 'reference'))->toEqualCanonicalizing([$fresh->reference, $filed->reference]);
});

it('pages with a cursor and sorts by when reports were sent', function (): void {
    $member = member();
    $old = ReportModel::factory()->by($member)->create(['submitted_at' => Carbon::now()->subDay()]);
    $new = ReportModel::factory()->by($member)->create(['submitted_at' => Carbon::now()]);

    $first = $this->actingAs($member)->getJson(route('heckler.reports.index', ['per_page' => 1]))->assertOk();

    expect($first->json('data.0.reference'))->toBe($new->reference);

    $second = $this->actingAs($member)->getJson(route('heckler.reports.index', ['per_page' => 1, 'cursor' => $first->json('meta.next_cursor')]))->assertOk();

    expect($second->json('data.0.reference'))->toBe($old->reference)
        ->and($this->actingAs($member)->getJson(route('heckler.reports.index', ['sort' => '-age']))->json('data.0.reference'))->toBe($old->reference);
});

it('shows a report to its sender without the internals', function (): void {
    $member = member();
    $report = ReportModel::factory()->filed()->by($member)->create(['reasoning' => 'Looks like a known export bug.', 'public_note' => 'Thanks, we are on it.']);

    $response = $this->actingAs($member)->getJson(route('heckler.reports.show', $report->reference))->assertOk();

    expect(array_keys($response->json('data')))->toEqualCanonicalizing(OWNER_FIELDS)
        ->and($response->json('data.public_note'))->toBe('Thanks, we are on it.')
        ->and($response->getContent())
        ->not->toContain('Looks like a known export bug.')
        ->not->toContain((string) $report->issue_key)
        ->not->toContain($report->id)
        ->not->toContain($report->idempotency_key);
});

it('shows every field but the ids to view-any', function (): void {
    $report = ReportModel::factory()->filed()->create(['reasoning' => 'Looks like a known export bug.']);

    $data = $this->actingAs(admin('Admin'))->getJson(route('heckler.reports.show', $report->reference))->assertOk()->json('data');

    expect($data)
        ->status->toBe('filed')
        ->reasoning->toBe('Looks like a known export bug.')
        ->issue_key->toBe($report->issue_key)
        ->reporter->toBe(['type' => $report->user_type, 'id' => $report->user_id])
        ->and($data)->not->toHaveKeys(['id', 'idempotency_key', 'message_hash']);
});

it('answers 404 to a stranger, as for a reference that does not exist', function (string $route, string $method): void {
    $report = ReportModel::factory()->awaitingReview()->by(user('Owner'))->create();

    $this->actingAs(member())->json($method, route($route, $report->reference), ['contact_consent' => false])->assertNotFound();
    $this->actingAs(member('Other Member'))->json($method, route($route, 'FB-DOESNOTEXIST'), ['contact_consent' => false])->assertNotFound();
})->with([
    ['heckler.reports.show', 'GET'],
    ['heckler.reports.consent', 'PATCH'],
    ['heckler.reports.approve', 'POST'],
    ['heckler.reports.retry', 'POST'],
    ['heckler.reports.dismiss', 'POST'],
]);

it('lets only the sender change their consent', function (): void {
    $member = member();
    $report = ReportModel::factory()->consented()->by($member)->create();

    $this->actingAs($member)->patchJson(route('heckler.reports.consent', $report->reference), ['contact_consent' => false])
        ->assertOk()
        ->assertJsonPath('data.contact_consent', false);

    $this->actingAs(admin('Admin'))->patchJson(route('heckler.reports.consent', $report->reference), ['contact_consent' => true])->assertForbidden();

    expect($report->fresh()?->contact_consent)->toBeFalse();
});

it('keeps consent the sender\'s with authorization off', function (): void {
    config(['heckler.authorization.enabled' => false]);
    $report = ReportModel::factory()->consented()->by(user('Owner'))->create();

    $this->actingAs(user())->patchJson(route('heckler.reports.consent', $report->reference), ['contact_consent' => false])->assertForbidden();

    expect($report->fresh()?->contact_consent)->toBeTrue();
});

it('approves with manage, answering 202 and queueing filing', function (): void {
    config(['heckler.filing.enabled' => true]);
    Heckler::fakeTracker();
    $report = ReportModel::factory()->awaitingReview()->create();

    $this->actingAs(admin('Admin'))->postJson(route('heckler.reports.approve', $report->reference), ['priority' => 'high'])
        ->assertAccepted()
        ->assertJsonPath('data.status', 'filing')
        ->assertJsonPath('data.priority', 'high');

    expect($this->pipeline->filing)->toBe([$report->reference]);
});

it('retries with manage, answering 202', function (): void {
    $report = ReportModel::factory()->failed()->create(['triaged_at' => null]);

    $this->actingAs(admin('Admin'))->postJson(route('heckler.reports.retry', $report->reference))->assertAccepted();

    expect($this->pipeline->triage)->toBe([$report->reference]);
});

it('dismisses with manage, with a public note', function (): void {
    $report = ReportModel::factory()->awaitingReview()->create();

    $this->actingAs(admin('Admin'))->postJson(route('heckler.reports.dismiss', $report->reference), ['reason' => 'Not a product issue.', 'public_note' => 'This works as intended.'])
        ->assertOk()
        ->assertJsonPath('data.public_status', PublicStatus::Closed->value)
        ->assertJsonPath('data.public_note', 'This works as intended.');
});

it('refuses the sender the admin operations with 403', function (string $route): void {
    $member = member();
    $report = ReportModel::factory()->awaitingReview()->by($member)->create();

    $this->actingAs($member)->postJson(route($route, $report->reference))->assertForbidden();
})->with(['heckler.reports.approve', 'heckler.reports.retry', 'heckler.reports.dismiss']);

it('answers the status guards with 422 keyed report', function (): void {
    $report = ReportModel::factory()->filed()->create();

    $this->actingAs(admin('Admin'))->postJson(route('heckler.reports.dismiss', $report->reference))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('report');
    $this->actingAs(admin('Second Admin'))->postJson(route('heckler.reports.retry', $report->reference))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('report');
});

it('serves no routes while its routes or heckler itself are off', function (string $key): void {
    $this->rebootWith([$key => false]);

    expect(Route::has('heckler.reports.index'))->toBeFalse()
        ->and(Route::has('heckler.attachments.show'))->toBeFalse();
})->with(['heckler.routes.enabled', 'heckler.enabled']);

it('serves its routes under the configured prefix', function (): void {
    expect(route('heckler.reports.index', absolute: false))->toBe('/api/heckler/reports')
        ->and(route('heckler.attachments.show', ['report' => 'FB-1', 'attachment' => 'a'], false))->toBe('/api/heckler/reports/FB-1/attachments/a');
});
