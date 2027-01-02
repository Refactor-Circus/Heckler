<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use RefactorCircus\Heckler\Domains\Report\Enums\Flag;
use RefactorCircus\Heckler\Domains\Report\Enums\Priority;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\Sentiment;
use RefactorCircus\Heckler\Domains\Report\Events\ReportKeptInInboxActionEvent;
use RefactorCircus\Heckler\Domains\Report\Jobs\Concerns\RunsOnThePipeline;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Support\Pipeline;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Services\NullTracker;
use RefactorCircus\Heckler\Domains\Triage\Actions\TriageReportAction;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageReportData;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\Support\Redaction\Redactor;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

/**
 * Triage one report and route it (criterion 17). The payload is the
 * report's id only (criterion 25).
 *
 *  1. Claim it: `received`, `deferred` or `failed` to `triaging`, counting
 *     the attempt, by one conditional update. Lost: return.
 *  2. Triage it (TriageReportAction), or carry on untriaged while
 *     `triage.enabled` is off.
 *  3. Record the classification beside the reporter's own type, which is
 *     never overwritten, and route, in the same update:
 *     flagged → `flagged`; a type that does not file → `filed` with no
 *     issue (and ReportKeptInInboxActionEvent); the `null` tracker or
 *     `review` mode → `awaiting_review`; `auto` with filing allowed →
 *     `filing` and FileReportJob; filing not allowed → `deferred`.
 *
 * A rate limit puts the report back to `received` and releases the job
 * for as long as the tracker asked. Any other error puts it back too and
 * retries; after the last try triage fails open (`triage.fail_open`) or
 * the report fails.
 */
final class TriageReportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use RunsOnThePipeline;

    public function __construct(public string $reportId)
    {
        $this->onThePipeline();
    }

    /**
     * @throws Throwable
     */
    public function handle(Heckler $heckler, TriageReportAction $triage, Redactor $redactor, Repository $config, Pipeline $pipeline): void
    {
        $report = ReportModel::query()->find($this->reportId);

        if (! $report instanceof ReportModel || ! $heckler->allows(Heckler::FEEDBACK, null)) {
            return;
        }

        $claimed = Tables::db()->transaction(fn (): bool => $report->claim(
            [ReportStatus::Received, ReportStatus::Deferred, ReportStatus::Failed],
            ReportStatus::Triaging,
            countAttempt: true,
        ));

        if (! $claimed) {
            return;
        }

        $decision = $this->decide($report, $triage, $redactor, $config);

        if ($decision === null) {
            return;
        }

        $this->route($report, $decision, $heckler, $config, $pipeline);
    }

    /**
     * Triage the claimed report; null when a rate limit released the job.
     *
     * @throws Throwable
     */
    private function decide(ReportModel $report, TriageReportAction $triage, Redactor $redactor, Repository $config): ?TriageDecision
    {
        $data = new TriageReportData($report->message, $report->type, $report->page, $report->reference);

        try {
            return app(PackageRegistry::class)->get('heckler')->active('triage')
                ? $triage->execute($data)
                : TriageDecision::untriaged($redactor->redact($report->message)->text);
        } catch (TrackerRateLimitedException $exception) {
            $this->putBack($report);
            $this->release($exception->retryAfterSeconds);

            return null;
        } catch (Throwable $exception) {
            $decision = $this->isLastTry() ? $triage->failOpen($data) : null;

            if ($decision !== null) {
                return $decision;
            }

            // Left `triaging` on the last try, for failed() to fail.
            if (! $this->isLastTry()) {
                $this->putBack($report);
            }

            throw $exception;
        }
    }

    /**
     * The last try failed (or the job timed out): the report fails, with
     * the exception's class as its error. Logged by reference and class.
     */
    public function failed(?Throwable $exception = null): void
    {
        $report = ReportModel::query()->find($this->reportId);

        if ($report instanceof ReportModel && $exception !== null) {
            $error = self::errorCode($exception);

            // Released after a rate limit, it waits in `received`.
            if ($report->status === ReportStatus::Received) {
                $report->claim(ReportStatus::Received, ReportStatus::Triaging);
            }

            $report->claim(ReportStatus::Triaging, ReportStatus::Failed, ['last_error' => $error]);
        }

        if ($exception !== null) {
            self::logFailure('triage', $report, $exception);
        }
    }

    private function route(ReportModel $report, TriageDecision $decision, Heckler $heckler, Repository $config, Pipeline $pipeline): void
    {
        $to = match (true) {
            $decision->isFlagged() => ReportStatus::Flagged,
            ! (bool) $config->get("heckler.types.{$report->type}.file", true) => ReportStatus::Filed,
            app(Tracker::class)->name() === NullTracker::NAME,
            $config->get('heckler.filing.mode', 'review') !== 'auto' => ReportStatus::AwaitingReview,
            $this->filingAllowed($heckler) => ReportStatus::Filing,
            default => ReportStatus::Deferred,
        };

        $now = Carbon::now();

        $claimed = Tables::db()->transaction(fn (): bool => $report->claim(ReportStatus::Triaging, $to, [
            'suggested_type' => $decision->triaged ? $decision->type : null,
            'sentiment' => $decision->sentiment === null ? null : Sentiment::tryFrom($decision->sentiment),
            'priority' => $decision->priority === null ? null : Priority::tryFrom($decision->priority),
            'flag' => $decision->isFlagged() ? Flag::tryFrom($decision->flag) : null,
            'summary' => $decision->summary === '' ? null : $decision->summary,
            'reasoning' => $decision->reasoning === '' ? null : $decision->reasoning,
            'decision' => [
                'outcome' => $decision->outcome,
                'duplicate_of' => $decision->duplicateOf,
                'related_to' => $decision->relatedTo,
                'by' => 'triage',
            ],
            'triaged_at' => $now,
            'filed_at' => $to === ReportStatus::Filed ? $now : null,
            'last_error' => $to === ReportStatus::Deferred ? 'filing_off' : null,
        ]));

        if (! $claimed) {
            return;
        }

        if ($to === ReportStatus::Filed) {
            ReportKeptInInboxActionEvent::dispatch($report->reference, $report->type);
        }

        if ($to === ReportStatus::Filing) {
            $pipeline->dispatchFiling($report);
        }
    }

    /**
     * Back to `received`, for the retry to claim.
     */
    private function putBack(ReportModel $report): void
    {
        $report->claim(ReportStatus::Triaging, ReportStatus::Received);
    }
}
