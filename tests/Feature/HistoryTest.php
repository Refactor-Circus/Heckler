<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Mcp\HecklerServer;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Testing\FakePermissions;

/*
 * Keen's audit of Heckler (criterion 82), the history Heckler serves
 * through Keen 4 on its own route group and MCP server, and Cortex's pull
 * of its tools (criterion 84).
 */

uses(RebootsWithConfig::class);

beforeEach(function (): void {
    fakePipeline();
});

/**
 * The history tool Heckler's server takes from Keen, as a fresh context
 * offers it, or null while it is not offered.
 */
function hecklerHistoryTool(): ?Tool
{
    $tool = (new HecklerServer(new FakeTransporter))->createContext()->tools()
        ->first(fn (mixed $tool): bool => $tool instanceof Tool && $tool->name() === 'list-heckler-history-tool');

    return $tool instanceof Tool ? $tool : null;
}

it('serves its history on both surfaces by default, read strictly as booleans', function (): void {
    expect(config('heckler.keen.history.routes'))->toBeTrue()
        ->and(config('heckler.keen.history.mcp'))->toBeTrue()
        ->and(Keen::servesHistory('heckler', 'routes'))->toBeTrue()
        ->and(Keen::servesHistory('heckler', 'mcp'))->toBeTrue()
        ->and(Route::getRoutes()->getByName('heckler.history.index')?->uri())->toBe('api/heckler/history');
});

it('registers the history route inside its own group, behind its middleware', function (): void {
    $route = Route::getRoutes()->getByName('heckler.history.index');

    expect($route?->gatherMiddleware())->toContain('api', 'auth:api')
        ->and($route?->defaults['package'] ?? null)->toBe('heckler');
});

it('registers no history route while heckler.keen.history.routes is off', function (mixed $value): void {
    $this->rebootWith(['heckler.keen.history.routes' => $value]);

    expect(Route::getRoutes()->getByName('heckler.history.index'))->toBeNull()
        ->and(collect(Route::getRoutes())->contains(fn ($route): bool => $route->uri() === 'api/heckler/history'))->toBeFalse()
        ->and(Route::getRoutes()->getByName('heckler.reports.index'))->not->toBeNull();
})->with([
    'false' => [false],
    'the string "true", which is not the boolean' => ['true'],
]);

it('offers no history tool while heckler.keen.history.mcp is off', function (mixed $value): void {
    config()->set('heckler.keen.history.mcp', $value);
    $this->actingAs(admin());

    expect(hecklerHistoryTool())->toBeNull()
        ->and(offeredTools())->not->toContain('list-heckler-history-tool');
})->with([
    'false' => [false],
    'the integer 1, which is not the boolean' => [1],
]);

it('adds the history tool once, however often the context is built', function (): void {
    $this->actingAs(admin());
    $server = new HecklerServer(new FakeTransporter);

    $server->createContext();
    $names = $server->createContext()->tools()
        ->map(fn (mixed $tool): string => $tool instanceof Tool ? $tool->name() : (string) $tool)
        ->filter(fn (string $name): bool => $name === 'list-heckler-history-tool');

    expect($names)->toHaveCount(1);
});

it('declares no history tool of its own, and offers Keen\'s while it audits', function (): void {
    $this->actingAs(admin());

    $names = array_map(fn (string $tool): string => app($tool)->name(), HecklerServer::TOOLS);

    expect($names)->not->toContain('list-heckler-history-tool')
        ->and(hecklerHistoryTool()?->name())->toBe('list-heckler-history-tool')
        ->and(Keen::audits('heckler'))->toBeTrue();
});

it('decides who reads its history, refusing a guest', function (): void {
    expect(Keen::decidesHistory('heckler'))->toBeTrue()
        ->and(Keen::allowsHistory('heckler', null))->toBeFalse();

    $this->getJson(route('heckler.history.index'))->assertUnauthorized();
});

it('serves the whole history only with heckler.audit.view', function (): void {
    $permissions = FakePermissions::install();
    $member = member('Grace Hopper', $permissions);

    $this->actingAs($member)->getJson(route('heckler.history.index'))->assertForbidden();

    $permissions->grant($member, 'heckler.audit.view');

    $this->actingAs($member)->getJson(route('heckler.history.index'))->assertOk();
});

it('lets a report\'s sender and view-any read that report\'s history, and nobody else', function (): void {
    $owner = member();
    $report = ReportModel::factory()->by($owner)->create();

    expect(Keen::allowsHistory('heckler', $owner, $report))->toBeTrue()
        ->and(Keen::allowsHistory('heckler', admin('Admin'), $report))->toBeTrue()
        ->and(Keen::allowsHistory('heckler', member('Stranger'), $report))->toBeFalse();
});

it('lets every signed-in user read the history while authorization is off', function (): void {
    config()->set('heckler.authorization.enabled', false);

    $this->actingAs(user())->getJson(route('heckler.history.index'))->assertOk();
});

it('records what people do with reports, labelled by reference, with the text redacted', function (): void {
    Storage::fake('local');
    config(['heckler.attachments.enabled' => true]);
    $admin = admin();
    $this->actingAs($admin);

    $this->post(route('heckler.reports.store'), [
        'message' => 'My card 4111 1111 1111 1111 was charged twice on checkout.',
        'page' => '/checkout/secret-page',
        'metadata' => ['app_version' => 'build-778899'],
        'attachments' => [UploadedFile::fake()->createWithContent('private-invoice.png', testImage())],
    ], ['Accept' => 'application/json'])->assertCreated();

    $report = ReportModel::query()->sole();
    $report->update(['status' => 'triaging']);
    $report->update(['status' => 'awaiting_review']);

    $this->postJson(route('heckler.reports.dismiss', $report->reference), ['reason' => 'Billing handles this.', 'public_note' => 'Billing will refund you, Jane.'])->assertOk();

    $response = $this->getJson(route('heckler.history.index'))->assertOk();
    $entries = collect($response->json('data'));
    $stored = AuditEntryModel::query()->get();
    $dismissed = $stored->firstWhere('action', 'report.dismissed');

    expect($entries->pluck('action')->all())->toContain('report.submitted', 'attachments.stored', 'report.dismissed')
        ->and($entries->pluck('subject.label')->unique()->values()->all())->toBe([$report->reference])
        ->and($dismissed?->changes['status'] ?? null)->toBe(['awaiting_review', 'dismissed'])
        ->and($dismissed?->changes['public_note'][1] ?? null)->toBe('[redacted]');

    expect($response->getContent().json_encode($stored->toArray()))
        ->not->toContain('4111')
        ->not->toContain('charged twice')
        ->not->toContain('secret-page')
        ->not->toContain('build-778899')
        ->not->toContain('private-invoice')
        ->not->toContain('Jane');
});

it('redacts the report text fields in every entry about a report, and only there', function (): void {
    $hooks = app(AuditHooks::class);

    expect($hooks->redactedFor(ReportModel::class))->toContain('message', 'metadata', 'page', 'user_agent', 'public_note')
        ->and($hooks->redacted())->not->toContain('message')->not->toContain('metadata')->not->toContain('page')
        ->and($hooks->redactedFor(AuditEntryModel::class))->not->toContain('message');
});

it('records nothing and offers no history tool with auditing off', function (): void {
    config()->set('heckler.audit.enabled', false);
    $this->actingAs($admin = admin());

    expect(Keen::audits('heckler'))->toBeFalse()
        ->and(hecklerHistoryTool())->toBeNull();

    $this->getJson(route('heckler.history.index'))->assertNotFound();
});

it('is pulled by cortex, each tool under the package\'s name', function (): void {
    $tools = app(ToolRegistry::class);

    foreach (HecklerServer::TOOLS as $class) {
        $name = 'heckler__'.app($class)->name();

        expect($tools->has($name))->toBeTrue($name.' is not in Cortex\'s registry.')
            ->and(strlen($name))->toBeLessThanOrEqual(64);
    }

    expect($tools->tagsFor('heckler__submit-feedback-tool'))->toBe(['heckler']);
});
