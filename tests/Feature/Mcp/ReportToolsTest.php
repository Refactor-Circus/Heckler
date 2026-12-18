<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\ApproveFeedbackReportTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\DismissFeedbackReportTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\ListFeedbackReportsTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\RetryFeedbackReportTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\ShowFeedbackReportTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\UpdateFeedbackConsentTool;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Facades\Heckler;
use RefactorCircus\Heckler\Mcp\HecklerServer;
use RefactorCircus\Keystone\Testing\FakePermissions;

/*
 * The MCP tools mirroring every route (criteria 34, 36, 93): the same
 * requests and actions, the same refusals as tool errors.
 */

beforeEach(function (): void {
    $this->pipeline = fakePipeline();
});

const ADMIN_TOOLS = ['approve-feedback-report-tool', 'retry-feedback-report-tool', 'dismiss-feedback-report-tool'];

it('declares one tool per route', function (): void {
    $names = array_map(fn (string $tool): string => app($tool)->name(), HecklerServer::TOOLS);

    expect($names)->toBe([
        'submit-feedback-tool',
        'list-feedback-reports-tool',
        'show-feedback-report-tool',
        'update-feedback-consent-tool',
        'approve-feedback-report-tool',
        'retry-feedback-report-tool',
        'dismiss-feedback-report-tool',
    ]);
});

it('offers the admin tools only to manage or view-any holders', function (): void {
    $this->actingAs(member());

    expect(offeredTools())->not->toContain(...ADMIN_TOOLS)
        ->toContain('list-feedback-reports-tool', 'show-feedback-report-tool', 'update-feedback-consent-tool');

    $permissions = FakePermissions::install();
    $reviewer = user('Viewer');
    $permissions->grant($reviewer, 'heckler.reports.view-any');
    $this->actingAs($reviewer);

    expect(offeredTools())->toContain(...ADMIN_TOOLS);

    $this->actingAs(admin('Admin'));

    expect(offeredTools())->toContain(...ADMIN_TOOLS);
});

it('lists the caller\'s own reports, and every report only for view-any', function (): void {
    $member = member();
    $own = ReportModel::factory()->by($member)->create();
    ReportModel::factory()->create();
    $this->actingAs($member);

    mcpTool(ListFeedbackReportsTool::class)->assertOk()
        ->assertStructuredContentCount(1, 'data')
        ->assertStructuredContentPath('data.0.reference', $own->reference)
        ->assertStructuredContentMissingPath('data.0.status');

    mcpTool(ListFeedbackReportsTool::class, ['all' => true])->assertHasErrors(['Unauthorized.']);

    $this->actingAs(admin('Admin'));

    mcpTool(ListFeedbackReportsTool::class, ['all' => true, 'status' => 'received'])->assertOk()
        ->assertStructuredContentCount(2, 'data');
});

it('shows a report to its sender without the internals, and not to a stranger', function (): void {
    $member = member();
    $report = ReportModel::factory()->filed()->by($member)->create(['reasoning' => 'A known export bug.']);
    $this->actingAs($member);

    mcpTool(ShowFeedbackReportTool::class, ['report' => $report->reference])->assertOk()
        ->assertStructuredContentPath('data.reference', $report->reference)
        ->assertDontSee('A known export bug.')
        ->assertDontSee((string) $report->issue_key)
        ->assertDontSee($report->id);

    $this->actingAs(member('Stranger'));

    mcpTool(ShowFeedbackReportTool::class, ['report' => $report->reference])->assertHasErrors(['Not found.']);

    $this->actingAs(admin('Admin'));

    mcpTool(ShowFeedbackReportTool::class, ['report' => $report->reference])->assertOk()
        ->assertStructuredContentPath('data.issue_key', $report->issue_key)
        ->assertStructuredContentPath('data.reasoning', 'A known export bug.');
});

it('changes consent for the sender only', function (): void {
    $member = member();
    $report = ReportModel::factory()->consented()->by($member)->create();
    $this->actingAs(admin('Admin'));

    mcpTool(UpdateFeedbackConsentTool::class, ['report' => $report->reference, 'contact_consent' => false])->assertHasErrors();

    $this->actingAs($member);

    mcpTool(UpdateFeedbackConsentTool::class, ['report' => $report->reference, 'contact_consent' => false])->assertOk()
        ->assertStructuredContentPath('data.contact_consent', false);

    expect($report->fresh()?->contact_consent)->toBeFalse();
});

it('approves, retries and dismisses for manage holders', function (): void {
    config(['heckler.filing.enabled' => true]);
    Heckler::fakeTracker();
    $this->actingAs(admin('Admin'));
    $approve = ReportModel::factory()->awaitingReview()->create();
    $retry = ReportModel::factory()->failed()->create();
    $dismiss = ReportModel::factory()->flagged()->create();

    mcpTool(ApproveFeedbackReportTool::class, ['report' => $approve->reference, 'decision' => 'new'])->assertOk()
        ->assertStructuredContentPath('data.status', 'filing');
    mcpTool(RetryFeedbackReportTool::class, ['report' => $retry->reference])->assertOk();
    mcpTool(DismissFeedbackReportTool::class, ['report' => $dismiss->reference, 'public_note' => 'Not something we will change.'])->assertOk()
        ->assertStructuredContentPath('data.public_status', 'closed');

    expect($this->pipeline->filing)->toBe([$approve->reference])
        ->and($this->pipeline->triage)->toBe([$retry->reference])
        ->and($dismiss->fresh()?->status)->toBe(ReportStatus::Dismissed);
});

it('refuses the admin tools to a member, as their policy does', function (string $tool): void {
    $member = member();
    $report = ReportModel::factory()->awaitingReview()->by($member)->create();
    $this->actingAs($member);

    mcpTool($tool, ['report' => $report->reference])->assertHasErrors();

    expect($report->fresh()?->status)->toBe(ReportStatus::AwaitingReview);
})->with([ApproveFeedbackReportTool::class, RetryFeedbackReportTool::class, DismissFeedbackReportTool::class]);

it('answers the status guards with a tool error', function (): void {
    $report = ReportModel::factory()->filed()->create();
    $this->actingAs(admin('Admin'));

    mcpTool(DismissFeedbackReportTool::class, ['report' => $report->reference])
        ->assertHasErrors(['A filed report cannot be dismissed; close its issue instead.']);
});
