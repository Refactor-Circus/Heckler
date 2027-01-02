<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Events\StaleIssueKeysListedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\StaleIssueKeysListingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\StaleIssueKeysListingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * The issues the reconcile should read again (criterion 67): the distinct
 * issue keys of `filed` reports on this tracker whose `synced_at` is
 * missing or older than `$staleAfterMinutes`, least recently synced first,
 * at most `$limit`. One key stands for every report filed against it, so an
 * issue is read once however many duplicates follow it.
 *
 * It reads only. Internal: the sync domain's `heckler:sync` calls it, since
 * that domain may not query the report model itself (criterion 4).
 */
final class ListStaleIssueKeysAction extends Action
{
    /**
     * @return list<string>
     */
    protected function handle(string $tracker, int $staleAfterMinutes, int $limit): array
    {
        StaleIssueKeysListingActionEvent::dispatch($tracker, $staleAfterMinutes, $limit);

        try {
            $keys = $limit < 1 ? [] : $this->keys($tracker, Carbon::now()->subMinutes(max(0, $staleAfterMinutes)), $limit);
        } catch (Throwable $exception) {
            StaleIssueKeysListingFailedActionEvent::dispatch($exception, $tracker, $staleAfterMinutes, $limit);

            throw $exception;
        }

        StaleIssueKeysListedActionEvent::dispatch($tracker, $keys);

        return $keys;
    }

    /**
     * @return list<string>
     */
    private function keys(string $tracker, Carbon $cutoff, int $limit): array
    {
        $keys = ReportModel::query()
            ->where('tracker', $tracker)
            ->where('status', ReportStatus::Filed->value)
            ->whereNotNull('issue_key')
            ->where(fn (Builder $query): Builder => $query->whereNull('synced_at')->orWhere('synced_at', '<', $cutoff))
            ->groupBy('issue_key')
            ->selectRaw('issue_key, MIN(COALESCE(synced_at, created_at)) AS oldest_sync')
            ->orderBy('oldest_sync')
            ->orderBy('issue_key')
            ->limit($limit)
            ->pluck('issue_key')
            ->all();

        return array_values(array_filter($keys, fn (mixed $key): bool => is_string($key) && $key !== ''));
    }
}
