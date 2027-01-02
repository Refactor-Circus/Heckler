<?php

declare(strict_types=1);

/**
 * @return array<string, mixed>
 */
function composerManifest(): array
{
    /** @var array<string, mixed> $manifest */
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    return $manifest;
}

it('requires what it stands on and nothing else', function (): void {
    // CI's matrix pins the framework and adds Testbench to `require` before
    // it installs, so the framework's constraint and that entry are its own.
    $require = (array) composerManifest()['require'];
    unset($require['orchestra/testbench']);

    expect(array_keys($require))->toBe(['php', 'laravel/ai', 'laravel/framework', 'laravel/mcp', 'laravel/passport', 'refactor-circus/cortex', 'refactor-circus/impex', 'refactor-circus/keen', 'refactor-circus/keystone'])
        ->and($require['php'])->toBe('^8.5')
        ->and($require['refactor-circus/keystone'])->toStartWith('^4.')
        ->and($require['refactor-circus/keen'])->toStartWith('^4.')
        ->and($require['refactor-circus/cortex'])->toStartWith('^4.')
        ->and($require['refactor-circus/impex'])->toStartWith('^4.');
});

it('never names the packages it must not stand on', function (string $section, string $package): void {
    expect((array) (composerManifest()[$section] ?? []))->not->toHaveKey($package);
})->with(['require', 'require-dev', 'suggest'])->with([
    'refactor-circus/pennantplus',
    'refactor-circus/roster',
    'refactor-circus/atrium',
]);

it('installs Pennant for its own tests only', function (): void {
    expect((array) composerManifest()['require-dev'])->toHaveKey('laravel/pennant')
        ->and((array) composerManifest()['require'])->not->toHaveKey('laravel/pennant');
});

it('only suggests ext-gd, which stripping image metadata alone needs', function (): void {
    expect((array) composerManifest()['require'])->not->toHaveKey('ext-gd')
        ->and(array_keys((array) composerManifest()['suggest']))->toBe(['ext-gd'])
        ->and((string) ((array) composerManifest()['suggest'])['ext-gd'])->toContain('strip_metadata');
});

it('installs its suite packages from their repositories', function (): void {
    $urls = array_map(fn (mixed $repository): string => (string) ((array) $repository)['url'], (array) composerManifest()['repositories']);

    expect($urls)->toBe([
        'https://github.com/Refactor-Circus/Keystone.git',
        'https://github.com/Refactor-Circus/Cortex.git',
        'https://github.com/Refactor-Circus/Impex.git',
        'https://github.com/Refactor-Circus/Keen.git',
    ]);
});

it('runs the suite gate with composer test', function (): void {
    $scripts = (array) composerManifest()['scripts'];

    expect(array_values((array) $scripts['test']))->toBe(['@analyse', '@lint:check', '@test:types', '@test:unit'])
        ->and($scripts)->toHaveKeys(['local:install', 'local:update', 'client:generate']);
});

it('declares only its built front-end module in extra.atrium', function (): void {
    expect((array) ((array) composerManifest()['extra'])['atrium'])->toBe([
        'key' => 'heckler',
        'integration' => 'dist/atrium/integration.json',
        'scripts' => ['dist/atrium/atrium.js'],
        'styles' => ['dist/atrium/atrium.css'],
    ]);
});

it('is discovered by laravel with its provider and facade', function (): void {
    expect((array) ((array) ((array) composerManifest()['extra'])['laravel']))->toBe([
        'providers' => ['RefactorCircus\\Heckler\\HecklerServiceProvider'],
        'aliases' => ['Heckler' => 'RefactorCircus\\Heckler\\Facades\\Heckler'],
    ]);
});
