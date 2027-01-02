<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Jobs\Concerns;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Log;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Services\NullTracker;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

/**
 * What the pipeline's jobs share: the queue, tries and backoff from
 * `heckler.pipeline`, the filing check, and how a failure is written down
 * (the exception's class and code only, never its message, which a
 * vendor library might fill with report text).
 */
trait RunsOnThePipeline
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    private function onThePipeline(): void
    {
        $config = app(Repository::class);
        $connection = $config->get('heckler.pipeline.connection');
        $queue = $config->get('heckler.pipeline.queue');
        $tries = $config->get('heckler.pipeline.tries', 3);
        $backoff = $config->get('heckler.pipeline.backoff', [30, 120]);

        $this->onConnection(is_string($connection) && $connection !== '' ? $connection : null);
        $this->onQueue(is_string($queue) && $queue !== '' ? $queue : null);
        $this->tries = is_numeric($tries) && (int) $tries > 0 ? (int) $tries : 3;
        $seconds = array_map(fn (mixed $value): int => max(0, (int) $value), array_filter(is_array($backoff) ? $backoff : [$backoff], is_numeric(...)));
        $this->backoff = $seconds === [] ? [30, 120] : array_values($seconds);
    }

    /**
     * Whether a report may be written to the tracker now: the `filing` feature,
     * the `feedback` and `filing` switches (asked with no user, as a job
     * has none), and a tracker other than `null`.
     */
    private function filingAllowed(Heckler $heckler): bool
    {
        return app(PackageRegistry::class)->get('heckler')->active('filing')
            && $heckler->allows(Heckler::FEEDBACK, null)
            && $heckler->allows(Heckler::FILING, null)
            && app(Tracker::class)->name() !== NullTracker::NAME;
    }

    /**
     * Whether this run is the job's last try.
     */
    private function isLastTry(): bool
    {
        return $this->attempts() >= $this->tries;
    }

    /**
     * `last_error`: the exception's class and, when it has one, its code.
     */
    private static function errorCode(Throwable $exception): string
    {
        $code = $exception->getCode();

        return mb_substr(class_basename($exception).($code !== 0 && $code !== '' ? ':'.$code : ''), 0, 255);
    }

    /**
     * Log a failed report by its reference and the exception's class only.
     */
    private static function logFailure(string $stage, ?ReportModel $report, Throwable $exception): void
    {
        Log::warning("Heckler could not {$stage} a feedback report.", [
            'reference' => $report?->reference,
            'exception' => $exception::class,
        ]);
    }
}
