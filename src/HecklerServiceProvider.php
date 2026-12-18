<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler;

use Illuminate\Contracts\Foundation\Application;
use RefactorCircus\Heckler\Domains\DomainServiceProvider;
use RefactorCircus\Heckler\Exceptions\InvalidConfigurationException;
use RefactorCircus\Heckler\Mcp\HecklerServer;
use RefactorCircus\Heckler\Support\Authorization\HecklerAbilities;
use RefactorCircus\Heckler\Support\Redaction\PatternRedactor;
use RefactorCircus\Heckler\Support\Redaction\Redactor;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

class HecklerServiceProvider extends PackageServiceProvider
{
    /**
     * The filing modes `heckler.filing.mode` accepts.
     *
     * @var list<string>
     */
    public const array FILING_MODES = ['auto', 'review'];

    /**
     * What `heckler.tracker.include_reporter` accepts.
     *
     * @var list<string>
     */
    public const array REPORTER_MODES = ['none', 'pseudonymous', 'identity'];

    protected function definition(): Package
    {
        return Package::make('heckler', __NAMESPACE__)->label('Heckler')->server(HecklerServer::class);
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/heckler.php', 'heckler');

        $package = $this->registerPackage();

        $this->app->singleton(Heckler::class);

        // Resolved anew each time, so the switch is read per call.
        $this->app->bind(Redactor::class, fn (Application $app): Redactor => new PatternRedactor(
            $app->make(Heckler::class),
            $package->flag('redaction.enabled', true),
        ));

        $this->app->register(DomainServiceProvider::class);
    }

    public function boot(): void
    {
        $this->assertValidConfig();

        HecklerAbilities::define($this->app->make(Abilities::class));

        $this->registerPolicies();
        $this->registerNotFoundResponses();
        $this->registerMcpServer();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/heckler.php' => config_path('heckler.php'),
        ], ['heckler', 'heckler-config']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['heckler', 'heckler-migrations']);

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/heckler'),
        ], ['heckler', 'heckler-views']);
    }

    /**
     * Fail at boot on a filing mode or reporter setting Heckler does not
     * know, rather than file reports the wrong way later.
     *
     * @throws InvalidConfigurationException
     */
    private function assertValidConfig(): void
    {
        $config = $this->config();

        foreach ([
            'heckler.filing.mode' => [self::FILING_MODES, 'review'],
            'heckler.tracker.include_reporter' => [self::REPORTER_MODES, 'pseudonymous'],
        ] as $key => [$allowed, $default]) {
            $value = $config->get($key, $default);

            if (! in_array($value, $allowed, true)) {
                throw InvalidConfigurationException::notOneOf($key, $value, $allowed);
            }
        }
    }
}
