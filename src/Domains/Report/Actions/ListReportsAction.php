<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use RefactorCircus\Heckler\Domains\Report\Data\ListReportsData;
use RefactorCircus\Heckler\Domains\Report\Events\ReportsListedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportsListingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportsListingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Reports, a cursor page at a time (criterion 27): one person's, or every
 * report for the inbox, filtered and sorted by when they were sent. The
 * caller decides whose; the request checks `view-any` before asking for
 * everyone's.
 */
final class ListReportsAction extends Action
{
    /**
     * @param  Authenticatable|null  $owner  Only this person's reports; null lists every report.
     * @return CursorPaginator<int, ReportModel>
     */
    protected function handle(ListReportsData $data = new ListReportsData, ?Authenticatable $owner = null): CursorPaginator
    {
        ReportsListingActionEvent::dispatch($data);

        try {
            $result = $this->perform($data, $owner);
        } catch (Throwable $exception) {
            ReportsListingFailedActionEvent::dispatch($exception, $data);

            throw $exception;
        }

        ReportsListedActionEvent::dispatch($data);

        return $result;
    }

    /**
     * @return CursorPaginator<int, ReportModel>
     */
    private function perform(ListReportsData $data, ?Authenticatable $owner): CursorPaginator
    {
        $query = ReportModel::query()->with('attachments');

        if ($owner !== null) {
            $query->ownedBy($owner);
        }

        $this->filter($query, $data);

        // Newest first unless asked otherwise; the id breaks ties, so the
        // cursor is stable.
        $direction = in_array($data->sort, ['submitted_at', '-age'], true) ? 'asc' : 'desc';

        return $query->orderBy('submitted_at', $direction)
            ->orderBy('id', $direction)
            ->cursorPaginate($data->perPage, ['*'], 'cursor', $data->cursor);
    }

    /**
     * @param  Builder<ReportModel>  $query
     */
    private function filter(Builder $query, ListReportsData $data): void
    {
        $columns = [
            'status' => $data->status?->value,
            'public_status' => $data->publicStatus?->value,
            'type' => $data->type,
            'flag' => $data->flag?->value,
            'sentiment' => $data->sentiment?->value,
            'priority' => $data->priority?->value,
            'tracker' => $data->tracker,
            'issue_key' => $data->issueKey,
        ];

        foreach ($columns as $column => $value) {
            if ($value !== null) {
                $query->where($column, $value);
            }
        }

        if ($data->olderThanHours !== null) {
            $query->olderThanHours($data->olderThanHours);
        }

        if ($data->overdue !== null) {
            $query->whereOverdue($data->overdue);
        }
    }
}
