<?php

declare(strict_types=1);

use Dedoc\Scramble\ScrambleServiceProvider;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route as Router;
use Workbench\App\Providers\WorkbenchServiceProvider;

/**
 * Boots Scramble and the workbench provider, which holds the one Scramble
 * configuration `composer client:generate` and this test both read.
 */
trait ExportsOpenApi
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            ...parent::getPackageProviders($app),
            ScrambleServiceProvider::class,
            WorkbenchServiceProvider::class,
        ];
    }
}

uses(ExportsOpenApi::class);

const HECKLER_OPENAPI_REGENERATE = 'openapi.json is out of date: run `composer client:generate` and commit the result.';

/**
 * @return array<string, mixed>
 */
function committedOpenApi(): array
{
    /** @var array<string, mixed> $document */
    $document = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/openapi.json'), true, flags: JSON_THROW_ON_ERROR);

    return $document;
}

/**
 * Each operation of the committed document, as `METHOD /path` (relative to
 * the prefix) by its operation id, which Scramble takes from the route name.
 *
 * @return array<string, string>
 */
function documentedOperations(): array
{
    $operations = [];

    foreach ((array) committedOpenApi()['paths'] as $path => $methods) {
        foreach ((array) $methods as $method => $operation) {
            if (in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                $operations[(string) ((array) $operation)['operationId']] = strtoupper((string) $method).' '.$path;
            }
        }
    }

    ksort($operations);

    return $operations;
}

it('commits the document a fresh export gives', function (): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'heckler-openapi-');

    try {
        expect(Artisan::call('scramble:export', ['--path' => $path]))->toBe(0);

        /** @var array<string, mixed> $exported */
        $exported = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    } finally {
        @unlink($path);
    }

    expect($exported == committedOpenApi())->toBeTrue(HECKLER_OPENAPI_REGENERATE);
});

it('stamps the client with the document it was generated from', function (): void {
    $document = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 2).'/openapi.json'));

    expect(trim((string) file_get_contents(dirname(__DIR__, 2).'/client/openapi.sha256')))->toBe(hash('sha256', $document), HECKLER_OPENAPI_REGENERATE);
});

it('documents every route under the prefix, and no other, with paths relative to it', function (): void {
    $prefix = trim((string) config('heckler.routes.prefix'), '/');
    $routes = [];

    foreach (Router::getRoutes()->getRoutes() as $route) {
        /** @var Route $route */
        $name = (string) $route->getName();

        if (! str_starts_with($route->uri(), $prefix.'/') || $name === '') {
            continue;
        }

        $methods = array_values(array_diff($route->methods(), ['HEAD']));
        $routes[$name] = [$methods, '/'.preg_replace('/\{(\w+):\w+\}/', '{$1}', substr($route->uri(), strlen($prefix) + 1))];
    }

    ksort($routes);
    $documented = documentedOperations();

    // Heckler's nine routes and the history, which Keen serves.
    expect(array_keys($documented))->toBe(array_keys($routes))
        ->and($documented)->toHaveCount(10);

    foreach ($documented as $name => $operation) {
        [$method, $path] = explode(' ', $operation, 2);

        expect($path)->not->toStartWith('/api')
            ->and($path)->toBe($routes[$name][1], $name)
            // A `Route::match` (the unsubscribe link: GET shows, POST is the
            // one-click) is documented once, by its first method.
            ->and($routes[$name][0])->toContain($method);
    }
});

it('names the report and attachment schemas from the resources', function (): void {
    $document = committedOpenApi();

    expect($document['info']['title'] ?? null)->toBe('Heckler')
        ->and($document['servers'][0]['url'] ?? null)->toBe('http://localhost/api/heckler')
        ->and(array_keys((array) $document['components']['schemas']))->toContain('ReportResource', 'StoreReportRequest', 'ApproveReportRequest', 'DismissReportRequest');

    /** @var array{properties: array<string, mixed>, required: list<string>} $report */
    $report = $document['components']['schemas']['ReportResource'];

    expect($report['required'])->toContain('reference', 'public_status', 'contact_consent')
        ->and(array_keys($report['properties']))->toContain('status', 'age_hours', 'overdue', 'issue_url')
        ->and(array_keys($report['properties']))->not->toContain('id', 'idempotency_key', 'user_agent');
});

it('ships a built client', function (): void {
    $client = dirname(__DIR__, 2).'/client';

    expect($client.'/dist/index.js')->toBeFile()
        ->and($client.'/dist/index.d.ts')->toBeFile()
        ->and($client.'/src/schema.d.ts')->toBeFile()
        ->and((string) file_get_contents($client.'/src/index.ts'))->toContain('export function createHecklerClient')
        ->and((string) file_get_contents($client.'/package.json'))->toContain('"name": "@refactor-circus/heckler-client"');
});
