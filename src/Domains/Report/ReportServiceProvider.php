<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use RefactorCircus\Heckler\Domains\Report\Events\ReportSubmittedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Listeners\StartReportPipeline;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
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
        $this->app->make(Dispatcher::class)->listen(ReportSubmittedActionEvent::class, StartReportPipeline::class);

        $this->registerSubmitLimiter();

        // The JSON API is off with Heckler itself, as well as with its routes switch.
        if ($this->package()->flag('enabled', true)) {
            $this->loadApiRoutesFrom(__DIR__.'/routes.php');
        }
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
