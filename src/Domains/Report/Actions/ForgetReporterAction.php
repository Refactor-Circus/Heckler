<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Data\ReporterData;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterForgettingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterForgettingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterForgottenActionEvent;
use RefactorCircus\Heckler\Domains\Report\Jobs\RedactTrackerCopyJob;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\RedactsContent;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerException;
use RefactorCircus\Heckler\Domains\Tracker\Services\NullTracker;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

/**
 * Erase a reporter (criterion 73, GDPR Art. 17, decision Q-7): delete
 * every report they sent and every attachment file of those reports.
 *
 * Before the rows go it collects the tracker copies Heckler wrote: the
 * description of an issue it created (outcome `new`) and the comment it
 * posted on an existing one (outcome `duplicate`, by its
 * `issue_comment_id`). While filing is allowed and the report's driver
 * supports `RedactsContent`, a RedactTrackerCopyJob per copy replaces that
 * text with an erasure notice after commit. Every other copy (no
 * capability, filing off, a duplicate without a comment id) is named in
 * the finished event for the host to handle. Other people's comments, the
 * issue history and the vendor's backups are out of Heckler's reach.
 * Internal only: run from `heckler:forget`.
 */
final class ForgetReporterAction extends Action
{
    public function __construct(
        private readonly Heckler $heckler,
        private readonly TrackerManager $trackers,
    ) {}

    /**
     * @return array{reports: int, attachments: int, redaction_queued: list<string>, left_for_host: list<string>}
     */
    protected function handle(ReporterData $data): array
    {
        ReporterForgettingActionEvent::dispatch($data->userType, $data->userId);

        try {
            $result = $this->perform($data);
        } catch (Throwable $exception) {
            ReporterForgettingFailedActionEvent::dispatch($exception, $data->userType, $data->userId);

            throw $exception;
        }

        ReporterForgottenActionEvent::dispatch(
            $data->userType,
            $data->userId,
            $result['reports'],
            $result['attachments'],
            $result['redaction_queued'],
            $result['left_for_host'],
        );

        return $result;
    }

    /**
     * @return array{reports: int, attachments: int, redaction_queued: list<string>, left_for_host: list<string>}
     */
    private function perform(ReporterData $data): array
    {
        return Tables::db()->transaction(function () use ($data): array {
            $reports = ReportModel::query()
                ->where('user_type', $data->userType)
                ->where('user_id', $data->userId)
                ->get(['id', 'tracker', 'outcome', 'issue_key', 'issue_comment_id']);

            [$jobs, $left] = $this->trackerCopies($reports->all());
            $ids = $reports->modelKeys();

            $attachments = AttachmentModel::purge(AttachmentModel::query()->whereIn('report_id', $ids));
            $deleted = (int) ReportModel::query()->whereKey($ids)->toBase()->delete();

            foreach ($jobs as $job) {
                dispatch($job)->afterCommit();
            }

            return [
                'reports' => $deleted,
                'attachments' => $attachments,
                'redaction_queued' => array_values(array_unique(array_map(fn (RedactTrackerCopyJob $job): string => $job->issueKey, $jobs))),
                'left_for_host' => array_values(array_unique($left)),
            ];
        });
    }

    /**
     * The redaction jobs to queue, and the issue keys left for the host.
     *
     * @param  array<int, ReportModel>  $reports
     * @return array{0: list<RedactTrackerCopyJob>, 1: list<string>}
     */
    private function trackerCopies(array $reports): array
    {
        $jobs = [];
        $left = [];

        foreach ($reports as $report) {
            if ($report->tracker === null || $report->issue_key === null || $report->outcome === null) {
                continue;
            }

            $commentId = $report->outcome === TriageOutcome::Duplicate ? $report->issue_comment_id : null;
            $redactable = $report->outcome === TriageOutcome::New || $commentId !== null;

            if ($redactable && $this->canRedact($report->tracker)) {
                $jobs[] = new RedactTrackerCopyJob($report->tracker, $report->issue_key, $commentId);
            } else {
                $left[] = $report->issue_key;
            }
        }

        return [$jobs, $left];
    }

    /**
     * Whether Heckler may write to this report's tracker now and can edit
     * what it wrote there.
     */
    private function canRedact(string $tracker): bool
    {
        if (! app(PackageRegistry::class)->get('heckler')->active('filing')
            || ! $this->heckler->allows(Heckler::FEEDBACK, null)
            || ! $this->heckler->allows(Heckler::FILING, null)) {
            return false;
        }

        try {
            $driver = $this->trackers->driver($tracker);
        } catch (TrackerException) {
            return false;
        }

        return $driver->name() !== NullTracker::NAME
            && $driver instanceof RedactsContent
            && $driver->supports(TrackerCapability::RedactsContent);
    }
}
