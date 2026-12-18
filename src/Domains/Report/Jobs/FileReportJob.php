<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Actions\FileReportAction;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Jobs\Concerns\RunsOnThePipeline;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use RefactorCircus\Heckler\Exceptions\PseudonymKeyMissingException;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\Support\Tables;
use Throwable;

/**
 * File one report that is `filing` (criteria 19, 20). The payload is the
 * report's id only (criterion 25).
 *
 *  1. Filing not allowed (config, the `feedback` and `filing` switches, a
 *     real tracker): `deferred`, and the job ends well, never in
 *     `failed_jobs`.
 *  2. Outbound cap: `filing.max_per_hour` reports already filed in the
 *     last hour: `deferred` with `last_error = cap`.
 *  3. Attachments: with `require_clean_scan` on, wait while a scan is
 *     pending (a delayed copy of this job, for up to `scan_wait_minutes`
 *     from the upload), then file without the unscanned files. An
 *     infected file parks the report at `awaiting_review` for a person,
 *     until a reviewer approves it after the scan.
 *  4. Claim: the report stays `filing` (`filing → filing` is no
 *     transition); the claim is one conditional update that counts the
 *     attempt where `attempts` is still what this job read. Lost: return.
 *  5. FileReportAction, with the decision rebuilt from the row.
 *
 * A rate limit leaves the report `filing`, its pre-claim status, and
 * releases the job for as long as the tracker asked. A missing pseudonym
 * key fails at once. failed() moves the report to `failed`.
 */
final class FileReportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use RunsOnThePipeline;

    public const string CAP = 'cap';

    public const string INFECTED = 'attachment_infected';

    public const string FILING_OFF = 'filing_off';

    /**
     * Seconds between two looks at pending scans.
     */
    public const int SCAN_POLL_SECONDS = 60;

    public function __construct(public string $reportId)
    {
        $this->onThePipeline();
    }

    /**
     * @throws Throwable
     */
    public function handle(Heckler $heckler, FileReportAction $file, Repository $config): void
    {
        $report = ReportModel::query()->find($this->reportId);

        if (! $report instanceof ReportModel || $report->status !== ReportStatus::Filing) {
            return;
        }

        if (! $this->filingAllowed($heckler)) {
            $this->defer($report, self::FILING_OFF);

            return;
        }

        if ($this->overCap($config)) {
            $this->defer($report, self::CAP);

            return;
        }

        if (! $this->attachmentsReady($report, $config)) {
            return;
        }

        $seen = $report->attempts;

        if (! $this->claim($report, $seen)) {
            return;
        }

        try {
            $file->execute($report, $this->decision($report));
        } catch (TrackerRateLimitedException $exception) {
            $this->release($exception->retryAfterSeconds);
        } catch (PseudonymKeyMissingException $exception) {
            $this->fail($exception);
        }
    }

    /**
     * The last try failed (or the job timed out): `failed`, with the
     * exception's class as its error. Logged by reference and class.
     */
    public function failed(?Throwable $exception = null): void
    {
        $report = ReportModel::query()->find($this->reportId);

        if ($report instanceof ReportModel && $exception !== null) {
            $report->claim(ReportStatus::Filing, ReportStatus::Failed, ['last_error' => self::errorCode($exception)]);
        }

        if ($exception !== null) {
            self::logFailure('file', $report, $exception);
        }
    }

    private function defer(ReportModel $report, string $reason): void
    {
        Tables::db()->transaction(fn (): bool => $report->claim(ReportStatus::Filing, ReportStatus::Deferred, ['last_error' => $reason]));
    }

    /**
     * Whether `filing.max_per_hour` reports already reached the tracker in
     * the last hour (OWASP LLM10, API4:2023).
     */
    private function overCap(Repository $config): bool
    {
        $max = $config->get('heckler.filing.max_per_hour', 60);

        if (! is_numeric($max)) {
            return false;
        }

        return ReportModel::query()
            ->whereNotNull('tracker')
            ->where('filed_at', '>=', Carbon::now()->subHour())
            ->count() >= max(0, (int) $max);
    }

    /**
     * Whether the attachments let the report be filed now (criterion 20).
     * A pending scan within `scan_wait_minutes` queues a later look; an
     * infected file not yet seen by a reviewer parks the report.
     */
    private function attachmentsReady(ReportModel $report, Repository $config): bool
    {
        /** @var Collection<int, AttachmentModel> $attachments */
        $attachments = $report->attachments()->get();

        $infected = $attachments->filter(fn (AttachmentModel $file): bool => $file->scan_status === ScanStatus::Infected);

        if ($infected->isNotEmpty()) {
            $scannedAt = $infected->max(fn (AttachmentModel $file): ?Carbon => $file->scanned_at);

            if ($report->reviewed_at === null || ($scannedAt instanceof Carbon && $report->reviewed_at->lt($scannedAt))) {
                Tables::db()->transaction(fn (): bool => $report->claim(ReportStatus::Filing, ReportStatus::AwaitingReview, ['last_error' => self::INFECTED]));

                return false;
            }
        }

        if (! (bool) $config->get('heckler.attachments.require_clean_scan', true)) {
            return true;
        }

        $pending = $attachments->filter(fn (AttachmentModel $file): bool => $file->scan_status === ScanStatus::Pending);

        if ($pending->isEmpty()) {
            return true;
        }

        $minutes = $config->get('heckler.attachments.scan_wait_minutes', 30);
        $uploadedAt = $pending->min(fn (AttachmentModel $file): ?Carbon => $file->created_at);
        $waitUntil = ($uploadedAt instanceof Carbon ? $uploadedAt->copy() : Carbon::now())->addMinutes(is_numeric($minutes) ? max(0, (int) $minutes) : 30);

        if (Carbon::now()->gte($waitUntil)) {
            return true;
        }

        // A fresh copy, so waiting spends none of this job's tries.
        self::dispatch($this->reportId)->delay(min(self::SCAN_POLL_SECONDS, max(1, (int) ceil(Carbon::now()->diffInSeconds($waitUntil, true)))));

        return false;
    }

    /**
     * Claim the report for this run: it stays `filing`, and `attempts`
     * goes up only if no other run took it since this one read it.
     */
    private function claim(ReportModel $report, int $seen): bool
    {
        $affected = Tables::db()->transaction(fn (): int => ReportModel::query()
            ->whereKey($report->getKey())
            ->where('status', ReportStatus::Filing->value)
            ->where('attempts', $seen)
            ->increment('attempts', 1, ['updated_at' => Carbon::now()]));

        if ($affected !== 1) {
            return false;
        }

        $report->refresh();

        return true;
    }

    /**
     * The decision filing acts on, from the row: the stored decision (a
     * reviewer's or triage's) with the report's type and classification.
     */
    private function decision(ReportModel $report): TriageDecision
    {
        $stored = $report->decision ?? [];

        return TriageDecision::fromArray([
            'outcome' => $stored['outcome'] ?? TriageDecision::NEW,
            'duplicate_of' => $stored['duplicate_of'] ?? null,
            'related_to' => $stored['related_to'] ?? null,
            'type' => $report->suggested_type ?? $report->type,
            'sentiment' => $report->sentiment?->value,
            'priority' => $report->priority?->value,
            'flag' => $report->flag->value ?? TriageDecision::NO_FLAG,
            'summary' => $report->summary ?? '',
            'reasoning' => $report->reasoning ?? '',
            'triaged' => $report->triaged_at !== null && $report->suggested_type !== null,
        ]);
    }
}
