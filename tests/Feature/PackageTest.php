<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use RefactorCircus\Heckler\Domains\Attachment\AttachmentServiceProvider;
use RefactorCircus\Heckler\Domains\DomainServiceProvider;
use RefactorCircus\Heckler\Domains\Report\ReportServiceProvider;
use RefactorCircus\Heckler\Domains\Sync\SyncServiceProvider;
use RefactorCircus\Heckler\Domains\Tracker\TrackerServiceProvider;
use RefactorCircus\Heckler\Domains\Triage\TriageServiceProvider;
use RefactorCircus\Heckler\Exceptions\HecklerException;
use RefactorCircus\Heckler\Exceptions\InvalidConfigurationException;
use RefactorCircus\Heckler\Exceptions\PseudonymKeyMissingException;
use RefactorCircus\Heckler\Facades\Heckler as HecklerFacade;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\HecklerServiceProvider;
use RefactorCircus\Heckler\Mcp\HecklerServer;
use RefactorCircus\Heckler\Support\Authorization\HecklerAbilities;
use RefactorCircus\Heckler\Support\Organization;
use RefactorCircus\Heckler\Support\Redaction\PatternRedactor;
use RefactorCircus\Heckler\Support\Redaction\Redactor;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\ConfigShape;

uses(RebootsWithConfig::class);

it('registers with keystone as heckler, with its mcp server', function (): void {
    $package = app(PackageRegistry::class)->get('heckler');

    expect($package->label)->toBe('Heckler')
        ->and($package->server)->toBe(HecklerServer::class)
        ->and($package->authorizes())->toBeTrue()
        ->and(app(Heckler::class))->toBe(app(Heckler::class))
        ->and(HecklerFacade::getFacadeRoot())->toBe(app(Heckler::class))
        ->and(HecklerServer::TOOLS)->toHaveCount(7);
});

it('follows the suite config pattern', function (): void {
    ConfigShape::assertFollowsSuitePattern('heckler', dirname(__DIR__, 2).'/config/heckler.php');
});

it('documents every section of its config with a banner', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 2).'/config/heckler.php');
    $config = require dirname(__DIR__, 2).'/config/heckler.php';

    expect(array_keys($config))->toBe([
        'enabled', 'pseudonym_key', 'reference_prefix', 'types', 'submissions', 'rate_limit', 'context',
        'attachments', 'redaction', 'filing', 'pipeline', 'triage', 'tracker', 'public_status', 'sync',
        'notifications', 'sla', 'reporter', 'retention', 'tables', 'database', 'impex', 'audit', 'spotlight', 'keen', 'cortex',
        'routes', 'mcp', 'authorization', 'abilities', 'policies',
    ])->and(substr_count($source, '|--------------------------------------------------------------------------'))->toBeGreaterThanOrEqual(2 * 28);
});

it('defaults to the safe values', function (): void {
    expect(config('heckler.enabled'))->toBeTrue()
        ->and(config('heckler.pseudonym_key'))->toBeNull()
        ->and(config('heckler.reference_prefix'))->toBe('FR-')
        ->and(config('heckler.filing.enabled'))->toBeFalse()
        ->and(config('heckler.filing.mode'))->toBe('review')
        ->and(config('heckler.attachments.enabled'))->toBeFalse()
        ->and(config('heckler.redaction.at_rest'))->toBeFalse()
        ->and(config('heckler.tracker.driver'))->toBe('null')
        ->and(config('heckler.tracker.include_reporter'))->toBe('pseudonymous')
        ->and(config('heckler.routes.prefix'))->toBe('api/heckler')
        ->and(config('heckler.routes.unsubscribe_middleware'))->toBe(['api'])
        ->and(array_keys((array) config('heckler.types')))->toBe(['bug', 'idea', 'question', 'praise', 'other'])
        ->and(config('heckler.types.question.file'))->toBeFalse()
        ->and(config('heckler.tables'))->toBe(Tables::DEFAULTS);
});

it('registers exactly its five domain providers', function (): void {
    $providers = [ReportServiceProvider::class, AttachmentServiceProvider::class, TriageServiceProvider::class, TrackerServiceProvider::class, SyncServiceProvider::class];

    expect(app()->getProvider(DomainServiceProvider::class))->not->toBeNull();

    foreach ($providers as $provider) {
        expect(app()->getProvider($provider))->toBeInstanceOf($provider);
    }

    $registered = array_filter(array_keys(app()->getLoadedProviders()), fn (string $class): bool => str_starts_with($class, 'RefactorCircus\\Heckler\\Domains\\') && $class !== DomainServiceProvider::class);

    expect(array_values($registered))->toEqualCanonicalizing($providers);
});

it('declares its abilities, the member role getting only submit', function (): void {
    $abilities = app(Abilities::class);

    foreach (['heckler.reports.submit', 'heckler.reports.view-any', 'heckler.reports.manage', 'heckler.audit.view'] as $ability) {
        expect($abilities->has($ability))->toBeTrue($ability)
            ->and(HecklerAbilities::ABILITIES)->toHaveKey($ability);
    }

    expect(HecklerAbilities::ABILITIES)->toHaveCount(4)
        ->and(HecklerAbilities::grantTo(HecklerAbilities::SUBMIT))->toBe(['admin', 'member'])
        ->and(HecklerAbilities::grantTo(HecklerAbilities::VIEW_ANY))->toBe(['admin'])
        ->and(HecklerAbilities::grantTo(HecklerAbilities::MANAGE))->toBe(['admin'])
        ->and(HecklerAbilities::grantTo(HecklerAbilities::VIEW_AUDIT))->toBe(['admin'])
        ->and(HecklerAbilities::grantTo('heckler.unknown'))->toBe([]);
});

it('asks an ability by the name the config gives it', function (): void {
    config()->set('heckler.abilities.submit', 'feedback.send');

    expect(HecklerAbilities::name('submit'))->toBe('feedback.send')
        ->and(HecklerAbilities::name('manage'))->toBe('heckler.reports.manage')
        ->and(array_keys((array) config('heckler.abilities')))->toBe(array_keys(HecklerAbilities::KEYS));
});

it('refuses to boot with an unknown filing mode', function (): void {
    expect(fn () => $this->rebootWith(['heckler.filing.mode' => 'yolo']))
        ->toThrow(InvalidConfigurationException::class, 'heckler.filing.mode');

    // Boot cleanly again, so the test tears down a whole application.
    $this->rebootWith([]);
});

it('refuses to boot with an unknown reporter setting', function (): void {
    expect(fn () => $this->rebootWith(['heckler.tracker.include_reporter' => 'everything']))
        ->toThrow(InvalidConfigurationException::class, 'heckler.tracker.include_reporter');

    // Boot cleanly again, so the test tears down a whole application.
    $this->rebootWith([]);
});

it('boots with every allowed filing mode and reporter setting', function (string $mode, string $reporter): void {
    $this->rebootWith(['heckler.filing.mode' => $mode, 'heckler.tracker.include_reporter' => $reporter]);

    expect(config('heckler.filing.mode'))->toBe($mode);
})->with(['auto', 'review'])->with(['none', 'pseudonymous', 'identity']);

it('names the env var when the pseudonym key is missing', function (): void {
    $exception = new PseudonymKeyMissingException;

    expect($exception)->toBeInstanceOf(HecklerException::class)
        ->and($exception->getMessage())->toContain('HECKLER_PSEUDONYM_KEY');
});

it('passes every switch when the host sets no gate', function (string $switch): void {
    expect(HecklerFacade::allows($switch, user()))->toBeTrue()
        ->and(HecklerFacade::allows($switch, null))->toBeTrue();
})->with(Heckler::SWITCHES);

it('asks the host gate per call, with the switch and the user', function (): void {
    $user = user();
    $calls = [];

    HecklerFacade::gateUsing(function (string $switch, ?Authenticatable $who) use (&$calls): bool {
        $calls[] = [$switch, $who?->getAuthIdentifier()];

        return $switch !== 'filing';
    });

    expect(HecklerFacade::allows('feedback', $user))->toBeTrue()
        ->and(HecklerFacade::allows('submit', null))->toBeTrue()
        ->and(HecklerFacade::allows('filing', $user))->toBeFalse()
        ->and($calls)->toBe([['feedback', $user->getKey()], ['submit', null], ['filing', $user->getKey()]]);
});

it('turns every switch off while heckler is disabled', function (string $switch): void {
    config()->set('heckler.enabled', 'false');

    expect(HecklerFacade::allows($switch, user()))->toBeFalse();
})->with(Heckler::SWITCHES);

it('refuses a switch it does not know', function (): void {
    HecklerFacade::allows('everything', null);
})->throws(InvalidArgumentException::class, 'everything');

it('resolves the organization through the host hook', function (): void {
    $user = user();

    expect(HecklerFacade::organizationFor($user))->toBeNull();

    HecklerFacade::organizationUsing(fn (Authenticatable $who): array => ['type' => 'team', 'id' => 7, 'name' => 'Analytical Engines']);

    expect(HecklerFacade::organizationFor($user))->toEqual(new Organization('team', '7', 'Analytical Engines'));

    $team = user('Team Babbage');
    HecklerFacade::organizationUsing(fn (Authenticatable $who): Model => $team);

    expect(HecklerFacade::organizationFor($user))->toEqual(new Organization($team->getMorphClass(), (string) $team->getKey(), 'Team Babbage'));

    HecklerFacade::organizationUsing(fn (Authenticatable $who): ?Model => null);

    expect(HecklerFacade::organizationFor($user))->toBeNull();
});

it('reads facts, the report url and the notifier through the host hooks', function (): void {
    $report = user();

    expect(HecklerFacade::facts($report))->toBe([])
        ->and(HecklerFacade::reportUrl($report))->toBeNull()
        ->and(HecklerFacade::notifier())->toBeNull()
        ->and(HecklerFacade::attachmentScanner())->toBeNull();

    $notify = fn (): bool => true;
    $scan = fn (): bool => true;

    HecklerFacade::factsUsing(fn (Model $model): array => ['Plan' => 'Pro', 'Seats' => null, 'Bad' => ['nested'], 3 => 'numeric key'])
        ->reportUrlUsing(fn (Model $model): string => 'https://app.test/feedback/'.$model->getKey())
        ->notifyUsing($notify)
        ->scanAttachmentsUsing($scan);

    expect(HecklerFacade::facts($report))->toBe(['Plan' => 'Pro', 'Seats' => null])
        ->and(HecklerFacade::reportUrl($report))->toBe('https://app.test/feedback/'.$report->getKey())
        ->and(HecklerFacade::notifier())->toBe($notify)
        ->and(HecklerFacade::attachmentScanner())->toBe($scan);
});

it('binds the redactor to the pattern redactor, honouring the switch per call', function (): void {
    expect(app(Redactor::class))->toBeInstanceOf(PatternRedactor::class)
        ->and(app(Redactor::class)->redact('ada@example.com')->text)->toBe('[redacted:email]');

    HecklerFacade::redactUsing(fn (string $text): string => str_replace('ACME', '[redacted:customer]', $text));

    expect(app(Redactor::class)->redact('ACME')->text)->toBe('[redacted:customer]');

    config()->set('heckler.redaction.enabled', false);

    expect(app(Redactor::class)->redact('ada@example.com')->text)->toBe('ada@example.com');
});

it('keeps its tables on the configured connection', function (): void {
    expect(Tables::name('reports'))->toBe('heckler_reports')
        ->and(Tables::name('attachments'))->toBe('heckler_attachments')
        ->and(Tables::connection())->toBeNull();

    config()->set('heckler.database.connection', 'feedback');
    config()->set('heckler.tables.reports', 'feedback_reports');

    expect(Tables::connection())->toBe('feedback')
        ->and(Tables::name('reports'))->toBe('feedback_reports')
        ->and(Tables::name('attachments'))->toBe('heckler_attachments');

    // The migration rolls back on the configured connection after the test.
    config()->set('heckler.database.connection', null);
});

it('serves web mcp behind auth by default', function (): void {
    $route = collect(Route::getRoutes())->first(fn ($route): bool => $route->uri() === 'mcp/heckler' && in_array('POST', $route->methods(), true));

    expect($route?->gatherMiddleware())->toContain('auth:api');

    $this->postJson('mcp/heckler', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
});

it('serves no web mcp when it is switched off', function (): void {
    $this->rebootWith(['heckler.mcp.web.enabled' => false]);

    expect(collect(Route::getRoutes())->contains(fn ($route): bool => $route->uri() === 'mcp/heckler'))->toBeFalse();
});

it('publishes its config, migrations and views under their tags', function (): void {
    expect(array_keys(ServiceProvider::pathsToPublish(HecklerServiceProvider::class, 'heckler-config')))->toHaveCount(1)
        ->and(array_keys(ServiceProvider::pathsToPublish(HecklerServiceProvider::class, 'heckler-migrations')))->toHaveCount(1)
        ->and(array_keys(ServiceProvider::pathsToPublish(HecklerServiceProvider::class, 'heckler-views')))->toHaveCount(1);
});

it('signs in to the api guard as well as the session', function (): void {
    $user = user();

    $this->be($user);

    expect(auth()->guard('api')->user())->toBe($user)
        ->and($user)->toBeInstanceOf(User::class);
});
