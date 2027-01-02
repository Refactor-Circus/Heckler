<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Laravel\Mcp\Server\Attributes\Name;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\Mcp\HecklerServer;
use RefactorCircus\Heckler\Support\Authorization\HecklerAbilities;

/*
 * Docs (criteria 90, 91): the README names every config section, MCP tool,
 * ability, facade hook and console command, read from the code itself so a
 * new one cannot ship undocumented. CHANGELOG.md and the Boost skill ship.
 * Framework-free: files are read from disk and classes by reflection.
 */

/**
 * A file of the package, read from the package root.
 */
function hecklerDocument(string $path): string
{
    $file = dirname(__DIR__, 2).'/'.$path;

    expect(is_file($file))->toBeTrue("{$path} is missing.");

    return (string) file_get_contents($file);
}

/**
 * A `## ` section of the README, from its heading to the next `## ` heading.
 */
function readmeSection(string $heading): string
{
    $pattern = '/^## '.preg_quote($heading, '/').'\s*$.*?(?=^## |\z)/ms';

    expect(preg_match($pattern, hecklerDocument('README.md'), $matches))->toBe(1, "README.md has no \"{$heading}\" section.");

    return $matches[0];
}

/**
 * The MCP tool names `HecklerServer::TOOLS` offers, as laravel/mcp names
 * them: a `#[Name]` attribute, else a `$name` default, else the kebab-cased
 * class basename.
 *
 * @return list<string>
 */
function hecklerToolNames(): array
{
    return array_map(static function (string $tool): string {
        $class = new ReflectionClass($tool);
        $attribute = $class->getAttributes(Name::class)[0] ?? null;

        if ($attribute !== null) {
            return (string) $attribute->getArguments()[0];
        }

        $default = $class->getDefaultProperties()['name'] ?? '';

        return is_string($default) && $default !== '' ? $default : Str::kebab($class->getShortName());
    }, array_values(HecklerServer::TOOLS));
}

/**
 * The console command names, read from the `$signature` of every command
 * class in the domains.
 *
 * @return list<string>
 */
function hecklerCommandNames(): array
{
    $names = [];

    foreach (glob(dirname(__DIR__, 2).'/src/Domains/*/Console/Commands/*.php') ?: [] as $file) {
        if (preg_match('/\$signature\s*=\s*[\'"](heckler:[a-z-]+)/', (string) file_get_contents($file), $matches) === 1) {
            $names[] = $matches[1];
        }
    }

    sort($names);

    return $names;
}

/**
 * The host hooks of the `Heckler` class: every public `*Using()`,
 * `extend*()` and `fake*()` method.
 *
 * @return list<string>
 */
function hecklerHooks(): array
{
    $hooks = [];

    foreach ((new ReflectionClass(Heckler::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        $name = $method->getName();

        if (! $method->isStatic() && preg_match('/(Using$|^extend|^fake)/', $name) === 1) {
            $hooks[] = $name;
        }
    }

    sort($hooks);

    return $hooks;
}

it('names every config section in the README configuration section', function (): void {
    $config = require dirname(__DIR__, 2).'/config/heckler.php';
    $section = readmeSection('Configuration');

    expect($config)->toBeArray()->not->toBeEmpty();

    foreach (array_keys($config) as $key) {
        expect($section)->toContain("`{$key}`");
    }
});

it('names every MCP tool', function (): void {
    expect(hecklerToolNames())->toBe([
        'submit-feedback-tool',
        'list-feedback-reports-tool',
        'show-feedback-report-tool',
        'update-feedback-consent-tool',
        'approve-feedback-report-tool',
        'retry-feedback-report-tool',
        'dismiss-feedback-report-tool',
    ]);

    foreach (hecklerToolNames() as $tool) {
        expect(hecklerDocument('README.md'))->toContain("`{$tool}`");
    }
});

it('names every ability', function (): void {
    expect(array_keys(HecklerAbilities::ABILITIES))->toHaveCount(4);

    foreach (array_keys(HecklerAbilities::ABILITIES) as $ability) {
        expect(readmeSection('Permissions'))->toContain("`{$ability}`");
    }
});

it('names every facade hook', function (): void {
    expect(hecklerHooks())->toBe([
        'extendTracker',
        'factsUsing',
        'fakeTracker',
        'fakeTriage',
        'gateUsing',
        'notifyUsing',
        'organizationUsing',
        'redactUsing',
        'reportUrlUsing',
        'scanAttachmentsUsing',
    ]);

    foreach (hecklerHooks() as $hook) {
        expect(hecklerDocument('README.md'))->toContain("Heckler::{$hook}(");
    }
});

it('names every console command', function (): void {
    expect(hecklerCommandNames())->toBe(['heckler:export', 'heckler:forget', 'heckler:prune', 'heckler:retry', 'heckler:sync']);

    foreach (hecklerCommandNames() as $command) {
        expect(hecklerDocument('README.md'))->toContain("`{$command}");
    }
});

it('covers the sections criterion 90 asks for', function (string $heading): void {
    expect(readmeSection($heading))->not->toBeEmpty();
})->with([
    'Installation',
    'Local-only mode',
    'Types',
    'The pipeline and review mode',
    'Jira',
    'Sync and reconcile',
    'Kill switches',
    'How triage is kept safe',
    'Privacy',
    'Attachments and scanning',
    'Notifications',
    'Accessibility',
    'HTTP API',
    'MCP',
    'Atrium',
    'Permissions',
    'Testing your app',
    'Writing a tracker driver',
    'Not built yet',
    'What is not verified',
    'Configuration',
]);

it('documents the decisions hosts must act on', function (string $needle): void {
    expect(hecklerDocument('README.md'))->toContain($needle);
})->with([
    'webhook endpoint' => ['channels/heckler.jira'],
    'shared secret only (Q-8)' => ['X-Hub-Signature'],
    'pseudonym key (Q-10)' => ['HECKLER_PSEUDONYM_KEY'],
    'inbox hook event (Q-6)' => ['ReportKeptInInboxActionEvent'],
    'tracker redaction (Q-7)' => ['RedactsContent'],
    'one-click unsubscribe' => ['List-Unsubscribe-Post'],
    'redaction limits' => ['does not guarantee'],
    'Passport guard' => ['auth:api'],
    'Pennant flags' => ['Laravel Pennant', 'heckler.submissions'],
    'agent fake' => ['HecklerTriageAgent::fake('],
]);

it('ships a changelog entry and the Boost skill', function (): void {
    expect(hecklerDocument('CHANGELOG.md'))->toContain('## [Unreleased]')->toContain('### Added');

    $skill = hecklerDocument('resources/boost/skills/heckler-development/SKILL.md');

    expect($skill)->toStartWith("---\nname: heckler-development\n")
        ->toContain('Heckler::gateUsing(')
        ->toContain('Heckler::fakeTracker(')
        ->toContain('Heckler::fakeTriage(');
});
