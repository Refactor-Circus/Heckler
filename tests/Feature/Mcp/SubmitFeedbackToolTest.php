<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\SubmitFeedbackTool;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Facades\Heckler;

/*
 * The submit tool (criteria 35, 36, 92): its input, description, answer,
 * registration and the reporter it records.
 */

beforeEach(function (): void {
    $this->pipeline = fakePipeline();
});

it('takes the message, a configured type, consent, the page and metadata, and no reporter', function (): void {
    config(['heckler.types' => ['bug' => ['label' => 'Bug', 'file' => true, 'tracker_type' => 'Bug'], 'other' => ['label' => 'Other', 'file' => true, 'tracker_type' => 'Task']]]);

    $schema = (new SubmitFeedbackTool)->toArray()['inputSchema'];

    expect(array_keys($schema['properties']))->toEqualCanonicalizing(['message', 'type', 'contact_consent', 'page', 'metadata'])
        ->and($schema['required'])->toBe(['message'])
        ->and($schema['properties']['type']['enum'])->toBe(['bug', 'other'])
        ->and($schema['properties']['contact_consent']['default'])->toBeFalse();
});

it('describes itself in product-neutral terms', function (): void {
    expect((new SubmitFeedbackTool)->description())
        ->toContain('a receipt, not a resolution')
        ->toContain('Pick the type that fits, or other')
        ->toContain('Set contact_consent to true only when the user has said they agree to be contacted about this report')
        ->toContain('do not invent details they did not give')
        ->toContain('leave out passwords, card numbers and other secrets')
        ->toContain('Submit once per distinct problem')
        ->not->toContain('legacy app');
});

it('answers with the reference, a receipt and not a promise', function (): void {
    $this->actingAs(member());

    $response = mcpTool(SubmitFeedbackTool::class, ['message' => 'The export button does nothing on orders.'])->assertOk();
    $report = ReportModel::query()->sole();

    $response->assertSee("Thanks — we've logged this as {$report->reference}. You can ask for its status at any time.")
        ->assertDontSee("We'll let you know when its status changes.");
});

it('promises an update only with consent', function (): void {
    $this->actingAs(member());

    mcpTool(SubmitFeedbackTool::class, ['message' => 'The export button does nothing on orders.', 'contact_consent' => true])
        ->assertOk()
        ->assertSee("We'll let you know when its status changes.");

    expect(ReportModel::query()->sole()->contact_consent)->toBeTrue();
});

it('records the surface and the serving server', function (): void {
    $this->actingAs(member());

    mcpTool(SubmitFeedbackTool::class, ['message' => 'The export button does nothing on orders.'])->assertOk();

    expect(ReportModel::query()->sole())->surface->toBe('mcp')->server->toBe('Heckler');
});

it('always records the signed-in user, whatever the arguments say', function (): void {
    $member = member();
    $other = user('Someone Else');
    $this->actingAs($member);

    mcpTool(SubmitFeedbackTool::class, [
        'message' => 'The export button does nothing on orders.',
        'user_id' => $other->getKey(),
        'user_type' => $other->getMorphClass(),
        'act_as' => $other->getKey(),
        'server' => 'forged',
    ])->assertOk();

    expect(ReportModel::query()->sole())
        ->isOwnedBy($member)->toBeTrue()
        ->server->toBe('Heckler');
});

it('rejects invalid input as a tool error', function (array $arguments): void {
    $this->actingAs(member());

    mcpTool(SubmitFeedbackTool::class, $arguments)->assertHasErrors();

    expect(ReportModel::query()->count())->toBe(0);
})->with([
    'no message' => [[]],
    'unknown type' => [['message' => 'The export button does nothing.', 'type' => 'rant']],
    'attachments' => [['message' => 'The export button does nothing.', 'attachments' => ['x']]],
]);

it('answers the abuse guards with a tool error', function (array $config, string $message): void {
    config($config);
    $member = member();
    ReportModel::factory()->by($member)->create();
    $this->actingAs($member);

    mcpTool(SubmitFeedbackTool::class, ['message' => $message])->assertHasErrors();

    expect(ReportModel::query()->count())->toBe(1);
})->with([
    'links' => [['heckler.submissions.max_links' => 1], 'See https://a.example and https://b.example please.'],
    'repeat' => [[], 'The export button does nothing when I click it on the orders page.'],
]);

it('answers the per-user rate with a tool error', function (): void {
    config(['heckler.rate_limit.per_user' => ['max' => 1, 'decay_seconds' => 3600]]);
    $this->actingAs(member());

    mcpTool(SubmitFeedbackTool::class, ['message' => 'The export button does nothing on orders.'])->assertOk();
    mcpTool(SubmitFeedbackTool::class, ['message' => 'A brand new report about imports.'])->assertHasErrors();

    expect(ReportModel::query()->count())->toBe(1);
});

it('is offered while feedback may be sent, filing on or off', function (): void {
    config(['heckler.filing.enabled' => false]);
    Heckler::gateUsing(fn (string $switch): bool => $switch !== 'filing');
    $this->actingAs(member());

    expect(offeredTools())->toContain('submit-feedback-tool');
});

it('is not offered, and refuses, while feedback cannot be sent', function (Closure $close): void {
    $close();
    $this->actingAs(member());

    expect(offeredTools())->not->toContain('submit-feedback-tool');

    mcpTool(SubmitFeedbackTool::class, ['message' => 'The export button does nothing.'])->assertHasErrors();

    expect(ReportModel::query()->count())->toBe(0);
})->with([
    'submissions off' => fn () => config(['heckler.submissions.enabled' => false]),
    'feedback switch off' => fn () => Heckler::gateUsing(fn (string $switch): bool => $switch !== 'feedback'),
    'submit switch off' => fn () => Heckler::gateUsing(fn (string $switch): bool => $switch !== 'submit'),
    'heckler off' => fn () => config(['heckler.enabled' => false]),
]);
