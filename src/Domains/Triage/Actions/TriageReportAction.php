<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage\Actions;

use Illuminate\Contracts\Config\Repository;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Triage\Contracts\Triager;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageReportData;
use RefactorCircus\Heckler\Domains\Triage\Events\ReportTriagedActionEvent;
use RefactorCircus\Heckler\Domains\Triage\Events\ReportTriagingActionEvent;
use RefactorCircus\Heckler\Domains\Triage\Events\ReportTriagingFailedActionEvent;
use RefactorCircus\Heckler\Support\Redaction\Redactor;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * Triage one report (criteria 37–44): redact the message, hand it with the
 * type and the page path to the triage agent, and return its guarded
 * advice. It writes nothing; the caller records the decision.
 *
 * It redacts itself, so no caller can send the model unredacted text
 * (criterion 70), and keeps only the page's path. Errors are not caught:
 * a provider error or a `TrackerRateLimitedException` goes to the queued
 * job, which retries, and after its last try calls `failOpen()`.
 *
 * Internal: run by the report pipeline, not offered over the API or MCP.
 */
final class TriageReportAction extends Action
{
    public function __construct(
        private readonly Redactor $redactor,
        private readonly Triager $triager,
        private readonly Repository $config,
    ) {}

    /**
     * @throws TrackerRateLimitedException
     */
    protected function handle(TriageReportData $data): TriageDecision
    {
        ReportTriagingActionEvent::dispatch($data->reference, $data->type);

        try {
            $decision = $this->triager->triage($this->redact($data), $data->type, self::pagePath($data->page));
        } catch (Throwable $exception) {
            ReportTriagingFailedActionEvent::dispatch($exception, $data->reference, $data->type);

            throw $exception;
        }

        ReportTriagedActionEvent::dispatch(
            $data->reference,
            $decision->outcome,
            $decision->duplicateOf,
            $decision->relatedTo,
            $decision->type,
            $decision->sentiment,
            $decision->priority,
            $decision->flag,
            $decision->triaged,
        );

        return $decision;
    }

    /**
     * The decision to carry on with once triage has failed for the last
     * time (criterion 44): `TriageDecision::untriaged()`, summarised from
     * the redacted message, while `heckler.triage.fail_open` is on; null
     * when it is off, and the report should fail instead.
     */
    public function failOpen(TriageReportData $data): ?TriageDecision
    {
        if (! (bool) $this->config->get('heckler.triage.fail_open', true)) {
            return null;
        }

        return TriageDecision::untriaged($this->redact($data));
    }

    /**
     * The page's path alone: a query string or fragment often carries a
     * token.
     */
    public static function pagePath(?string $page): ?string
    {
        if ($page === null || trim($page) === '') {
            return null;
        }

        $path = parse_url(trim($page), PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : null;
    }

    private function redact(TriageReportData $data): string
    {
        return $this->redactor->redact($data->message)->text;
    }
}
