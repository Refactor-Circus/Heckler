<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Heckler\Domains\Report\Events\ReportFiledActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportFilingActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportFilingFailedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\IssueBodyBuilder;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\LinksIssues;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\UploadsAttachments;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerTargetViolationException;
use RefactorCircus\Heckler\Domains\Tracker\Values\AttachmentUpload;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueSnapshot;
use RefactorCircus\Heckler\Domains\Tracker\Values\NewIssue;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use RefactorCircus\Heckler\Exceptions\PseudonymKeyMissingException;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Write a report to the tracker (criteria 20, 21, 61): every tracker write
 * the package makes for a report happens here.
 *
 *  - Already filed: an issue carrying the report's idempotency key exists
 *    (a create that timed out but went through), so it is recorded and
 *    nothing is written.
 *  - Duplicate: the issue the decision names exists in the target and is
 *    open, so the report is posted on it as a comment.
 *  - Otherwise a new issue, with the type's tracker type, the mapped
 *    priority when `triage.apply_priority` is on and the idempotency key;
 *    an unverified duplicate is filed as new. A related issue is linked
 *    where the driver can (a failed link is reported and swallowed), else
 *    named in the body. Forwardable attachments are uploaded where the
 *    driver can, else counted in the body; infected and unscanned files
 *    never leave the inbox.
 *
 * The outcome is recorded in one update, which moves the report from
 * `filing` to `filed` and derives its public status. The issue, its
 * target and its labels come from config only: nothing the reporter or
 * the model wrote can choose where a report goes.
 *
 * Internal: run by FileReportJob, not offered over the API or MCP.
 */
final class FileReportAction extends Action
{
    public function __construct(
        private readonly IssueBodyBuilder $bodies,
        private readonly Repository $config,
    ) {}

    /**
     * @throws TrackerRateLimitedException
     * @throws PseudonymKeyMissingException
     */
    protected function handle(ReportModel $report, TriageDecision $decision): ReportModel
    {
        $announced = [$report->id, $report->reference, $decision->outcome, $decision->duplicateOf];

        ReportFilingActionEvent::dispatch(...$announced);

        try {
            $tracker = app(Tracker::class);

            // Built before any write, so a missing pseudonym key writes nothing.
            $this->bodies->facts($report);

            $existing = $tracker->supports(TrackerCapability::NativeIdempotency) ? null : $tracker->findByIdempotencyKey($report->idempotency_key);

            if ($existing !== null) {
                return $this->record($report, $tracker, TriageOutcome::New, $existing, alreadyFiled: true, relatedKey: $decision->relatedTo);
            }

            if ($decision->isDuplicate()) {
                $filed = $this->comment($report, $tracker, $decision);

                if ($filed !== null) {
                    return $filed;
                }

                $decision = $decision->asNew();
            }

            return $this->create($report, $tracker, $decision);
        } catch (Throwable $exception) {
            ReportFilingFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }
    }

    /**
     * Post the report on the issue it duplicates, when that issue is in the
     * target and open; null otherwise (an unverified duplicate).
     */
    private function comment(ReportModel $report, Tracker $tracker, TriageDecision $decision): ?ReportModel
    {
        $issue = $decision->duplicateOf === null ? null : $tracker->find($decision->duplicateOf);

        if ($issue === null || ! $issue->isOpen()) {
            return null;
        }

        try {
            $commentId = $tracker->comment($issue->key, $this->bodies->comment($report, $decision));
        } catch (TrackerTargetViolationException) {
            return null;
        }

        return $this->record($report, $tracker, TriageOutcome::Duplicate, $issue, commentId: $commentId);
    }

    private function create(ReportModel $report, Tracker $tracker, TriageDecision $decision): ReportModel
    {
        $requireCleanScan = (bool) $this->config->get('heckler.attachments.require_clean_scan', true);
        $attachments = $report->attachments()->orderBy('id')->get();
        $forwardable = $attachments->filter(fn (AttachmentModel $file): bool => $file->scan_status->isForwardable($requireCleanScan))->values();
        $uploads = $tracker instanceof UploadsAttachments && $tracker->supports(TrackerCapability::UploadsAttachments);
        $links = $tracker instanceof LinksIssues && $tracker->supports(TrackerCapability::LinksIssues);

        $notes = [];

        if (! $uploads && $forwardable->isNotEmpty()) {
            $notes[] = $forwardable->count().' attachment(s) in the feedback inbox.';
        }

        $pending = $attachments->filter(fn (AttachmentModel $file): bool => $file->scan_status === ScanStatus::Pending)->count();
        $held = $attachments->count() - $forwardable->count() - $pending;

        if ($pending > 0) {
            $notes[] = $pending.' attachment(s) not forwarded: their scan did not finish in time. They are in the feedback inbox.';
        }

        if ($held > 0) {
            $notes[] = $held.' attachment(s) not forwarded: they did not pass the scan.';
        }

        $priority = (bool) $this->config->get('heckler.triage.apply_priority', false) ? $decision->priority : null;

        $issue = $tracker->create(new NewIssue(
            summary: $this->bodies->summary($report, $decision),
            body: $this->bodies->issue($report, $decision, $links ? null : $decision->relatedTo, $notes),
            trackerType: $this->trackerType($report->type),
            labels: [],
            priority: $priority,
            idempotencyKey: $report->idempotency_key,
        ));

        if ($links && $decision->relatedTo !== null) {
            try {
                $tracker->linkRelated($issue->key, $decision->relatedTo);
            } catch (TrackerException $exception) {
                report($exception);
            }
        }

        $uploaded = [];

        if ($uploads) {
            foreach ($forwardable as $file) {
                $id = $this->upload($tracker, $issue->key, $file);

                if ($id !== null) {
                    $uploaded[$file->id] = $id;
                }
            }
        }

        return $this->record($report, $tracker, TriageOutcome::New, $issue, relatedKey: $decision->relatedTo, uploaded: $uploaded);
    }

    /**
     * Upload one file; a failure is reported and the issue stands without
     * it (the file stays in the inbox).
     */
    private function upload(UploadsAttachments $tracker, string $key, AttachmentModel $file): ?string
    {
        $stream = Storage::disk($file->disk)->readStream($file->path);

        if (! is_resource($stream)) {
            return null;
        }

        try {
            return $tracker->attach($key, new AttachmentUpload($file->name, $file->mime, $stream, $file->size));
        } catch (TrackerException $exception) {
            report($exception);

            return null;
        } finally {
            // The driver may have closed it already.
            if (get_resource_type($stream) === 'stream') {
                fclose($stream);
            }
        }
    }

    /**
     * Record the outcome in one update: `filing` to `filed`, the issue, its
     * state and the derived public status.
     *
     * @param  array<string, string>  $uploaded  attachment id => the tracker's attachment id
     */
    private function record(
        ReportModel $report,
        Tracker $tracker,
        TriageOutcome $outcome,
        IssueSnapshot $issue,
        bool $alreadyFiled = false,
        ?string $relatedKey = null,
        ?string $commentId = null,
        array $uploaded = [],
    ): ReportModel {
        $now = Carbon::now();

        Tables::db()->transaction(function () use ($report, $tracker, $outcome, $issue, $relatedKey, $commentId, $uploaded, $now): void {
            $report->claim(ReportStatus::Filing, ReportStatus::Filed, [
                'outcome' => $outcome,
                'tracker' => $tracker->name(),
                'issue_id' => $issue->id,
                'issue_key' => $issue->key,
                'issue_url' => $issue->url,
                'related_key' => $outcome === TriageOutcome::Duplicate ? null : $relatedKey,
                'issue_comment_id' => $commentId,
                'issue_state' => $issue->state,
                'issue_resolution' => $issue->resolution,
                'filed_at' => $now,
                'synced_at' => $now,
                'last_error' => null,
            ]);

            foreach ($uploaded as $attachmentId => $trackerAttachmentId) {
                AttachmentModel::query()->whereKey($attachmentId)->update(['tracker_attachment_id' => $trackerAttachmentId]);
            }
        });

        ReportFiledActionEvent::dispatch($report->id, $report->reference, $outcome, $tracker->name(), $issue->key, $alreadyFiled);

        return $report;
    }

    /**
     * The tracker's issue type for a report type (`types.{type}.tracker_type`);
     * null lets the driver use its default.
     */
    private function trackerType(string $type): ?string
    {
        $trackerType = $this->config->get("heckler.types.{$type}.tracker_type");

        return is_string($trackerType) && $trackerType !== '' ? $trackerType : null;
    }
}
