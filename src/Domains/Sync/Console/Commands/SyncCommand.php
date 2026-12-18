<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Sync\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use RefactorCircus\Heckler\Domains\Report\Actions\ListStaleIssueKeysAction;
use RefactorCircus\Heckler\Domains\Sync\Actions\SyncIssueAction;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Heckler\Domains\Tracker\Values\TrackerTarget;

/**
 * `heckler:sync`: the reconcile (criterion 67). Schedule it hourly.
 *
 * It re-reads the issues of `filed` reports not synced for
 * `heckler.sync.reconcile.stale_after_minutes`, one read per issue however
 * many reports follow it, at most `sync.reconcile.max_per_run` issues, and
 * stops at the first rate limit. It needs no webhooks, so it is the whole
 * sync in poll-only mode. `--issue=KEY` syncs one issue now, stale or not.
 * Each issue goes through SyncIssueAction.
 */
final class SyncCommand extends Command
{
    protected $signature = 'heckler:sync
        {--issue= : Sync this one issue key now, whether or not it is stale}';

    protected $description = 'Re-read filed reports\' issues from the tracker and bring the reports in step';

    private const int DEFAULT_STALE_AFTER_MINUTES = 360;

    private const int DEFAULT_MAX_PER_RUN = 200;

    public function handle(Config $config, TrackerManager $trackers, ListStaleIssueKeysAction $stale, SyncIssueAction $sync): int
    {
        $issue = $this->option('issue');
        $issue = is_string($issue) && trim($issue) !== '' ? trim($issue) : null;

        if ($issue === null && ! filter_var($config->get('heckler.sync.reconcile.enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            $this->components->info('The reconcile is off (heckler.sync.reconcile.enabled).');

            return self::SUCCESS;
        }

        try {
            $target = $trackers->driver()->target();
        } catch (TrackerException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        /** @var list<string> $keys */
        $keys = $issue !== null ? [$issue] : $stale->execute(
            $target->driver,
            self::positive($config->get('heckler.sync.reconcile.stale_after_minutes'), self::DEFAULT_STALE_AFTER_MINUTES, allowZero: true),
            self::positive($config->get('heckler.sync.reconcile.max_per_run'), self::DEFAULT_MAX_PER_RUN),
        );

        return $this->sync($sync, $target, $keys);
    }

    /**
     * @param  list<string>  $keys
     */
    private function sync(SyncIssueAction $sync, TrackerTarget $target, array $keys): int
    {
        $synced = 0;
        $failed = 0;

        foreach ($keys as $key) {
            try {
                $sync->execute($target, $key);
                $synced++;
            } catch (TrackerRateLimitedException $e) {
                $this->components->warn(sprintf(
                    'The tracker is rate limiting; stopped after %d of %d issue(s). Retry after %d seconds.',
                    $synced,
                    count($keys),
                    $e->retryAfterSeconds,
                ));

                return self::FAILURE;
            } catch (TrackerException $e) {
                // One unreadable issue must not stop the rest, or the same
                // issue, always the stalest, would block every later run.
                report($e);
                $failed++;
            }
        }

        $this->components->info(sprintf('Synced %d issue(s)%s.', $synced, $failed > 0 ? sprintf('; %d could not be read', $failed) : ''));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private static function positive(mixed $value, int $default, bool $allowZero = false): int
    {
        if (! is_numeric($value)) {
            return $default;
        }

        $value = (int) $value;

        return $value > 0 || ($allowZero && $value === 0) ? $value : $default;
    }
}
