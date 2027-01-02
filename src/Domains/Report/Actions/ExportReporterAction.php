<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use Illuminate\Support\Carbon;
use RefactorCircus\Heckler\Domains\Report\Data\ReporterData;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterExportedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterExportingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterExportingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Resources\ReportResource;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Everything Heckler holds about one reporter, for an access or
 * portability request (criterion 73, GDPR Art. 15 and 20): each report
 * with the fields its sender sees (ReportResource without internals) and
 * its attachments' metadata, never the files. Internal only: run from
 * `heckler:export`.
 */
final class ExportReporterAction extends Action
{
    /**
     * @return array{reporter: array{type: string, id: string}, exported_at: string, reports: list<array<string, mixed>>}
     */
    protected function handle(ReporterData $data): array
    {
        ReporterExportingActionEvent::dispatch($data->userType, $data->userId);

        try {
            $reports = ReportModel::query()
                ->where('user_type', $data->userType)
                ->where('user_id', $data->userId)
                ->with('attachments')
                ->orderBy('submitted_at')
                ->orderBy('id')
                ->get();

            $document = [
                'reporter' => ['type' => $data->userType, 'id' => $data->userId],
                'exported_at' => Carbon::now()->toIso8601String(),
                'reports' => array_values($reports->map(fn (ReportModel $report): array => (new ReportResource($report))->resolve())->all()),
            ];
        } catch (Throwable $exception) {
            ReporterExportingFailedActionEvent::dispatch($exception, $data->userType, $data->userId);

            throw $exception;
        }

        ReporterExportedActionEvent::dispatch(
            $data->userType,
            $data->userId,
            $reports->count(),
            (int) $reports->sum(fn (ReportModel $report): int => $report->attachments->count()),
        );

        return $document;
    }
}
