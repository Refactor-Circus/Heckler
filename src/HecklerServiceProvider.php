<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\DomainServiceProvider;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Exceptions\InvalidConfigurationException;
use RefactorCircus\Heckler\Mcp\HecklerServer;
use RefactorCircus\Heckler\Support\Authorization\HecklerAbilities;
use RefactorCircus\Heckler\Support\Redaction\PatternRedactor;
use RefactorCircus\Heckler\Support\Redaction\Redactor;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Auth\Authorizer;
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

    /**
     * The report fields Keen never writes in clear (criterion 82).
     *
     * @var list<string>
     */
    public const array AUDIT_REDACTED = ['message', 'metadata', 'page', 'user_agent', 'public_note'];

    protected function definition(): Package
    {
        return Package::make('heckler', __NAMESPACE__)
            ->label('Heckler')
            ->server(HecklerServer::class)
            ->feature('api', config: 'routes.enabled', default: true)
            ->feature('mcp', config: 'mcp.web.enabled', default: true)
            ->feature('history.api', config: 'keen.history.routes', default: false, strict: true)
            ->feature('history.mcp', config: 'keen.history.mcp', default: false, strict: true)
            ->feature('cortex', config: 'cortex.enabled', default: true, everyone: true)
            ->feature('feedback', config: 'enabled', default: true)
            ->feature('submissions', config: 'submissions.enabled', default: true)
            ->feature('attachments', config: 'attachments.enabled', default: false)
            ->feature('triage', config: 'triage.enabled', default: true, everyone: true)
            ->feature('filing', config: 'filing.enabled', default: false, everyone: true)
            ->feature('notifications', config: 'notifications.enabled', default: true, everyone: true)
            ->feature('sync-webhooks', config: 'sync.webhooks.enabled', default: true, everyone: true)
            ->feature('keen', config: 'audit.enabled', default: true, everyone: true)
            ->feature('spotlight', config: 'spotlight.enabled', default: true);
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

        // Heckler serves its history route and tool through Keen when its
        // `heckler.keen.history.*` flags are on; it decides who reads them,
        // and how its records are named and redacted.
        $this->registerHistoryRule();
        $this->registerAuditHooks();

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
     * Who may read Heckler's history, which Heckler serves through Keen
     * (`Keen::historyRoutes()` in its routes, `Keen::historyTools()` on its
     * MCP server). Guests are refused.
     * The whole history needs `heckler.audit.view`; one report's history
     * needs `view` on it (`viewAny` on its class once it is gone). With
     * `heckler.authorization.enabled` off every signed-in user may read it.
     */
    private function registerHistoryRule(): void
    {
        Keen::authorizeHistory('heckler', function (?Authenticatable $user, Model|string|null $subject): bool {
            if ($user === null) {
                return false;
            }

            $authorizer = Authorizer::for($this->package());

            if (! $authorizer->enabled()) {
                return true;
            }

            if ($subject === null) {
                return $authorizer->allows($user, HecklerAbilities::name('view_audit'));
            }

            return Gate::forUser($user)->allows($subject instanceof Model ? 'view' : 'viewAny', $subject);
        });
    }

    /**
     * How Keen records Heckler's action events (criterion 82). The events
     * carry ids and references, never report text, so an entry's subject
     * is the report the event names (by `reportId`, else `reference`),
     * labelled by its reference. The report's text fields are redacted in
     * every snapshot and diff of an entry about a report (`redactFor()`,
     * scoped to `ReportModel`); attachments are labelled by id and are never
     * a subject, so their names never reach the log. Keen skips all of it
     * while `heckler.audit.enabled` is off.
     */
    private function registerAuditHooks(): void
    {
        $this->app->make(AuditHooks::class)
            ->label(ReportModel::class, fn (ReportModel $report): string => $report->reference)
            ->label(AttachmentModel::class, fn (AttachmentModel $attachment): string => $attachment->id)
            ->subject(static function (object $event): ?Model {
                if (! str_starts_with($event::class, __NAMESPACE__.'\\')) {
                    return null;
                }

                $id = property_exists($event, 'reportId') ? $event->reportId : null;
                $reference = property_exists($event, 'reference') ? $event->reference : null;

                return match (true) {
                    is_string($id) => ReportModel::query()->find($id),
                    is_string($reference) => ReportModel::query()->where('reference', $reference)->first(),
                    default => null,
                };
            })
            ->redactFor(ReportModel::class, ...self::AUDIT_REDACTED);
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
