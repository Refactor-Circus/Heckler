<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Testing\Arch;

const HECKLER_DOMAINS = __DIR__.'/../src/Domains';

const HECKLER_NAMESPACE = 'RefactorCircus\Heckler';

/**
 * Every PHP file of the package source, and of its migrations.
 *
 * @return list<string>
 */
function hecklerSourceFiles(bool $withMigrations = false): array
{
    $files = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file instanceof SplFileInfo && str_ends_with($file->getFilename(), '.php')) {
            $files[] = $file->getPathname();
        }
    }

    return $withMigrations ? [...$files, ...(glob(__DIR__.'/../database/migrations/*.php') ?: [])] : $files;
}

/**
 * The namespace of one domain, or of one part of it.
 */
function hecklerDomain(string $domain, string $part = ''): string
{
    return HECKLER_NAMESPACE.'\\Domains\\'.$domain.($part === '' ? '' : '\\'.$part);
}

arch()->preset()->php();

arch()->preset()->security();

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect(HECKLER_NAMESPACE)
    ->toUseStrictTypes();

arch()->preset()->refactorCircus();

arch('nothing uses Scramble, which only the workbench configures')
    ->expect(HECKLER_NAMESPACE)
    ->not->toUse('Dedoc\Scramble');

arch('nothing uses the packages heckler must not stand on')
    ->expect(HECKLER_NAMESPACE)
    ->not->toUse(['RefactorCircus\Atrium', 'RefactorCircus\Foundry', 'RefactorCircus\PennantPlus', 'RefactorCircus\Roster', 'Laravel\Pennant']);

arch('it requires exactly the packages it stands on')
    ->expect(function (): array {
        /** @var array{require: array<string, string>} $manifest */
        $manifest = json_decode((string) file_get_contents(__DIR__.'/../composer.json'), true, flags: JSON_THROW_ON_ERROR);

        return array_keys(array_diff_key($manifest['require'], ['orchestra/testbench' => true]));
    })
    ->toBe(['php', 'laravel/ai', 'laravel/framework', 'laravel/mcp', 'laravel/passport', 'refactor-circus/cortex', 'refactor-circus/impex', 'refactor-circus/keen', 'refactor-circus/keystone']);

arch('no code asks whether a class exists: every integration is a config switch')
    ->expect(fn (): array => array_values(array_map(
        fn (string $path): string => basename($path),
        array_filter(hecklerSourceFiles(), fn (string $path): bool => preg_match('/\b(class|interface|enum|trait)_exists\s*\(/', (string) file_get_contents($path)) === 1),
    )))
    ->toBeEmpty();

// Domain boundaries (criterion 4).

arch('the tracker domain imports nothing from the other domains')
    ->expect(hecklerDomain('Tracker'))
    ->not->toUse([hecklerDomain('Report'), hecklerDomain('Attachment'), hecklerDomain('Triage'), hecklerDomain('Sync')]);

arch('the triage domain depends on the tracker contract and values only')
    ->expect(hecklerDomain('Triage'))
    ->not->toUse([
        hecklerDomain('Report'),
        hecklerDomain('Attachment'),
        hecklerDomain('Sync'),
        hecklerDomain('Tracker', 'Services'),
        hecklerDomain('Tracker', 'Drivers'),
        hecklerDomain('Tracker', 'Rendering'),
        hecklerDomain('Tracker', 'Testing'),
        hecklerDomain('Tracker', 'TrackerServiceProvider'),
    ]);

arch('the sync domain calls the report domain only through its actions')
    ->expect(hecklerDomain('Sync'))
    ->not->toUse([
        hecklerDomain('Attachment'),
        hecklerDomain('Triage'),
        hecklerDomain('Report', 'Models'),
        hecklerDomain('Report', 'Http'),
        hecklerDomain('Report', 'Mcp'),
        hecklerDomain('Report', 'Jobs'),
        hecklerDomain('Report', 'Listeners'),
        hecklerDomain('Report', 'Notifications'),
        hecklerDomain('Report', 'Console'),
        hecklerDomain('Report', 'Policies'),
        hecklerDomain('Report', 'Support'),
        hecklerDomain('Report', 'ReportServiceProvider'),
    ]);

arch('the report domain never reaches into sync')
    ->expect(hecklerDomain('Report'))
    ->not->toUse(hecklerDomain('Sync'));

arch('the attachment domain imports nothing from triage, tracker or sync')
    ->expect(hecklerDomain('Attachment'))
    ->not->toUse([hecklerDomain('Triage'), hecklerDomain('Tracker'), hecklerDomain('Sync')]);

arch('redaction, abilities and the base exceptions depend on no domain')
    ->expect([HECKLER_NAMESPACE.'\Support\Redaction', HECKLER_NAMESPACE.'\Support\Authorization', HECKLER_NAMESPACE.'\Exceptions'])
    ->not->toUse(HECKLER_NAMESPACE.'\Domains');

// The suite's rules for actions, models, requests and tables.

arch('actions take their input as Data objects, not arrays')
    ->expect(fn (): array => array_values(array_filter(
        array_map(function (string $action): ?string {
            foreach ((new ReflectionMethod($action, 'handle'))->getParameters() as $parameter) {
                $type = $parameter->getType();

                if ($type instanceof ReflectionNamedType && $type->getName() === 'array' && in_array($parameter->getName(), ['data', 'filters', 'input', 'attributes', 'values'], true)) {
                    return $action.'::handle($'.$parameter->getName().')';
                }
            }

            return null;
        }, Arch::domainClasses(HECKLER_NAMESPACE, HECKLER_DOMAINS, 'Actions')),
    )))
    ->toBeEmpty();

arch('actions are final classes')
    ->expect(fn (): array => array_values(array_filter(
        Arch::domainClasses(HECKLER_NAMESPACE, HECKLER_DOMAINS, 'Actions'),
        fn (string $action): bool => ! (new ReflectionClass($action))->isFinal(),
    )))
    ->toBeEmpty();

arch('action input validates itself')
    ->expect(fn (): array => Arch::dataWithoutRules(Arch::domainClasses(HECKLER_NAMESPACE, HECKLER_DOMAINS, 'Data')))
    ->toBeEmpty();

arch('every action is reachable from the HTTP API and MCP')
    ->expect(fn (): array => parityGaps())
    ->toBeEmpty();

arch('every action dispatches a starting and a finished event')
    ->expect(fn (): array => Arch::actionEventGaps(HECKLER_DOMAINS.'/*/Actions/*.php'))
    ->toBeEmpty();

arch('actions write inside a transaction')
    ->expect(fn (): array => Arch::writesOutsideTransactions(HECKLER_DOMAINS.'/*/Actions/*.php'))
    ->toBeEmpty();

arch('every model fires an event for every lifecycle hook')
    ->expect(fn (): array => Arch::modelEventGaps(Arch::domainClasses(HECKLER_NAMESPACE, HECKLER_DOMAINS, 'Models')))
    ->toBeEmpty();

arch('requests validate once, with the Data rules, and build from what they validated')
    ->expect(fn (): array => array_values(array_filter(
        [...(glob(HECKLER_DOMAINS.'/*/Http/Requests/*.php') ?: []), ...(glob(HECKLER_DOMAINS.'/*/Mcp/Requests/*.php') ?: [])],
        fn (string $path): bool => str_contains((string) file_get_contents($path), 'Data::from('),
    )))
    ->toBeEmpty();

arch('every model has a policy in heckler.policies')
    ->expect(fn (): array => Arch::modelsWithoutPolicies(
        Arch::domainClasses(HECKLER_NAMESPACE, HECKLER_DOMAINS, 'Models'),
        (array) (require __DIR__.'/../config/heckler.php')['policies'],
    ))
    ->toBeEmpty();

arch('tables are named through Tables, never as literals')
    ->expect(fn (): array => Arch::literalTableNames(
        array_values(array_filter(hecklerSourceFiles(withMigrations: true), fn (string $path): bool => ! str_ends_with(str_replace('\\', '/', $path), 'Support/Tables.php'))),
        array_values(Tables::DEFAULTS),
    ))
    ->toBeEmpty();

arch('nothing reaches the default connection instead of Tables::db()')
    ->expect(fn (): array => Arch::defaultConnectionUses(hecklerSourceFiles(withMigrations: true)))
    ->toBeEmpty();
