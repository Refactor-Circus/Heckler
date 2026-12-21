<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Jobs\FileReportJob;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\ListFeedbackReportsTool;
use RefactorCircus\Heckler\Domains\Report\Mcp\Tools\ShowFeedbackReportTool;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Mcp\HecklerServer;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keystone\Testing\McpTools;

/*
 * Tracker credentials and webhook secrets never reach a resource, MCP
 * output, a Keen entry or a log line (criterion 76): a report is filed
 * through the real Jira driver on Http::fake, with every secret a marker,
 * then read back on every surface.
 */

const SECRET_API = 'https://api.atlassian.com/ex/jira/cloud-1/rest/api/3/';

const SECRET_TOKEN_URL = 'https://auth.atlassian.com/oauth/token';

/**
 * Every credential Heckler holds for the tracker, as configured or as the
 * token endpoint hands it out.
 *
 * @var list<string>
 */
const SECRET_MARKERS = [
    'SECRET-CLIENT-SECRET-9341',
    'SECRET-API-TOKEN-9341',
    'SECRET-WEBHOOK-9341',
    'SECRET-PREVIOUS-WEBHOOK-9341',
    'SECRET-ACCESS-TOKEN-9341',
];

beforeEach(function (): void {
    config([
        'heckler.pseudonym_key' => 'pseudonym-test-key',
        'heckler.filing.enabled' => true,
        'heckler.filing.mode' => 'auto',
        'heckler.tracker.driver' => 'jira',
        'heckler.tracker.jira.site_url' => 'https://acme.atlassian.net',
        'heckler.tracker.jira.cloud_id' => 'cloud-1',
        'heckler.tracker.jira.project_key' => 'FB',
        'heckler.tracker.jira.auth.oauth.client_id' => 'client-id',
        'heckler.tracker.jira.auth.oauth.client_secret' => 'SECRET-CLIENT-SECRET-9341',
        'heckler.tracker.jira.auth.basic.email' => 'bot@acme.test',
        'heckler.tracker.jira.auth.basic.token' => 'SECRET-API-TOKEN-9341',
        'heckler.tracker.jira.webhook.secret' => 'SECRET-WEBHOOK-9341',
        'heckler.tracker.jira.webhook.previous_secrets' => ['SECRET-PREVIOUS-WEBHOOK-9341'],
    ]);

    $this->logged = [];

    Event::listen(MessageLogged::class, function (MessageLogged $log): void {
        $this->logged[] = $log->message.' '.json_encode($log->context);
    });
});

/**
 * The markers, plus the Basic header the API token is sent in.
 *
 * @return list<string>
 */
function secretMarkers(): array
{
    return [...SECRET_MARKERS, base64_encode('bot@acme.test:SECRET-API-TOKEN-9341')];
}

it('keeps every tracker secret out of resources, mcp output, keen entries and logs', function (string $auth, Closure $fake, ReportStatus $status): void {
    config(['heckler.tracker.jira.auth.driver' => $auth]);
    Http::fake([SECRET_TOKEN_URL => Http::response(['access_token' => 'SECRET-ACCESS-TOKEN-9341', 'expires_in' => 3600, 'token_type' => 'Bearer']), ...$fake()]);

    $this->actingAs($admin = admin());
    $report = ReportModel::factory()->by($admin)->create(['status' => ReportStatus::Filing, 'triaged_at' => now()]);

    try {
        FileReportJob::dispatchSync($report->id);
    } catch (Throwable $exception) {
        (new FileReportJob($report->id))->failed($exception);
        $this->logged[] = $exception::class.' '.$exception->getMessage();
    }

    expect($report->fresh()?->status)->toBe($status);

    // The secrets were really used, so their absence below means something.
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), SECRET_API));

    $history = collect((new HecklerServer(new FakeTransporter))->createContext()->tools())
        ->first(fn (mixed $tool): bool => $tool instanceof Tool && $tool->name() === 'list-heckler-history-tool');

    expect($history)->toBeInstanceOf(Tool::class);

    $mcp = [
        McpTools::call(HecklerServer::class, ShowFeedbackReportTool::class, ['report' => $report->reference])->assertOk(),
        McpTools::call(HecklerServer::class, ListFeedbackReportsTool::class, ['all' => true])->assertOk(),
        McpTools::call(HecklerServer::class, $history, [])->assertOk(),
    ];

    foreach ($mcp as $response) {
        $response->assertDontSee(secretMarkers());
    }

    $surfaces = implode("\n", [
        $this->getJson(route('heckler.reports.show', $report->reference))->assertOk()->getContent(),
        $this->getJson(route('heckler.reports.index', ['all' => 1]))->assertOk()->getContent(),
        $this->getJson(route('heckler.history.index'))->assertOk()->getContent(),
        json_encode(AuditEntryModel::query()->get()->toArray()),
        json_encode($report->fresh()?->toArray()),
        ...$this->logged,
    ]);

    // A filed report was audited, so Keen's entries are part of what is checked.
    if ($status === ReportStatus::Filed) {
        expect(AuditEntryModel::query()->count())->toBeGreaterThan(0);
    }

    foreach (secretMarkers() as $marker) {
        expect($surfaces)->not->toContain($marker);
    }
})->with([
    'filed over oauth' => ['oauth', fn (): array => [
        SECRET_API.'search/jql' => Http::response(['issues' => []]),
        SECRET_API.'issue' => Http::response(jiraFixture('created'), 201),
    ], ReportStatus::Filed],
    'filed over basic auth' => ['basic', fn (): array => [
        SECRET_API.'search/jql' => Http::response(['issues' => []]),
        SECRET_API.'issue' => Http::response(jiraFixture('created'), 201),
    ], ReportStatus::Filed],
    'refused by jira, echoing the credentials' => ['basic', fn (): array => [
        SECRET_API.'*' => Http::response('Bad credentials: Basic '.base64_encode('bot@acme.test:SECRET-API-TOKEN-9341').' SECRET-API-TOKEN-9341 SECRET-WEBHOOK-9341', 500),
    ], ReportStatus::Failed],
]);
