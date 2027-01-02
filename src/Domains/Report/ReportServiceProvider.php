<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use RefactorCircus\Heckler\Domains\Report\Console\Commands\ExportCommand;
use RefactorCircus\Heckler\Domains\Report\Console\Commands\ForgetCommand;
use RefactorCircus\Heckler\Domains\Report\Console\Commands\PruneCommand;
use RefactorCircus\Heckler\Domains\Report\Console\Commands\RetryCommand;
use RefactorCircus\Heckler\Domains\Report\Events\ReportDismissedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportPublicStatusChangedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportSubmittedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Http\Controllers\UnsubscribeController;
use RefactorCircus\Heckler\Domains\Report\Listeners\NotifyReporterListener;
use RefactorCircus\Heckler\Domains\Report\Listeners\StartReportPipeline;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Keystone\Features\Features;
use RefactorCircus\Keystone\Support\ServiceProvider;

/**
 * Feedback reports: the model, its actions and events, the HTTP API, the MCP requests, the pipeline jobs, notifications and console commands.
 */
class ReportServiceProvider extends ServiceProvider
{
    /**
     * The named limiter on `POST reports` (criterion 15).
     */
    public const string SUBMIT_LIMITER = 'heckler-submit';

    public function register(): void {}

    public function boot(): void
    {
        $events = $this->app->make(Dispatcher::class);
        $events->listen(ReportSubmittedActionEvent::class, StartReportPipeline::class);
        $events->listen(ReportPublicStatusChangedActionEvent::class, NotifyReporterListener::class);
        $events->listen(ReportDismissedActionEvent::class, NotifyReporterListener::class);

        $this->loadViewsFrom(__DIR__.'/../../../resources/views', 'heckler');

        $this->registerSubmitLimiter();

        // The JSON API is off with Heckler itself, as well as with its routes switch.
        if ($this->package()->flag('enabled', true)) {
            $this->loadApiRoutesFrom(__DIR__.'/routes.php');
            $this->loadUnsubscribeRoute();
        }

        if ($this->app->runningInConsole()) {
            $this->commands([PruneCommand::class, RetryCommand::class, ExportCommand::class, ForgetCommand::class]);
        }
    }

    /**
     * The signed one-click unsubscribe link of notification mail
     * (criterion 78): under the API prefix but outside its auth group, on
     * `heckler.routes.unsubscribe_middleware` (default `['api']`) plus
     * `signed`, whose signature is its authentication. GET shows a
     * confirmation, POST (RFC 8058's one-click) withdraws consent. With
     * Pennant it stays open while the `heckler.api` flag is off: mail already
     * sent must keep its way out.
     */
    private function loadUnsubscribeRoute(): void
    {
        $package = $this->package();

        if (! $this->app->make(Features::class)->registers('heckler.api') || $this->routesAreCached()) {
            return;
        }

        $middleware = $this->app->make(Repository::class)->get('heckler.routes.unsubscribe_middleware', ['api']);
        $middleware = array_values(array_filter(is_array($middleware) ? $middleware : [$middleware], is_string(...)));

        Route::prefix($package->routePrefix())
            ->middleware([...$middleware, 'signed'])
            ->name($package->key.'.')
            ->group(function (): void {
                Route::match(['GET', 'POST'], 'reports/{report:reference}/unsubscribe', UnsubscribeController::class)->name('reports.unsubscribe');
            });
    }

    /**
     * The edge limiter on `POST reports`: `heckler.routes.submit_limiter`
     * (`max,minutes`, default 10 a minute), per user, else per IP. Over it
     * the route answers 429 with `Retry-After`. It protects the endpoint;
     * the per-user and per-organization caps of the submit action are
     * separate and answer 422 on every surface. The config is read per
     * request.
     */
    private function registerSubmitLimiter(): void
    {
        RateLimiter::for(self::SUBMIT_LIMITER, function (Request $request): Limit {
            [$max, $minutes] = self::submitLimit(config('heckler.routes.submit_limiter'));
            $user = $request->user();

            return Limit::perMinutes($minutes, $max)->by($user === null
                ? 'ip:'.$request->ip()
                : 'user:'.hash('sha256', implode(':', ReportModel::morphOf($user))));
        });
    }

    /**
     * `max,minutes` as two positive numbers, else 10 a minute.
     *
     * @return array{0: int, 1: int}
     */
    public static function submitLimit(mixed $setting): array
    {
        $parts = is_string($setting) ? array_map('trim', explode(',', $setting)) : [];
        $max = isset($parts[0]) && ctype_digit($parts[0]) && (int) $parts[0] > 0 ? (int) $parts[0] : 10;
        $minutes = isset($parts[1]) && ctype_digit($parts[1]) && (int) $parts[1] > 0 ? (int) $parts[1] : 1;

        return [$max, $minutes];
    }
}
