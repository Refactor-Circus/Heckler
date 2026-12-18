<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use RefactorCircus\Heckler\Domains\Triage\Actions\TriageReportAction;
use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;
use RefactorCircus\Heckler\Exceptions\PseudonymKeyMissingException;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Heckler\Support\Redaction\Redactor;

/**
 * The text Heckler writes to the tracker for a report (criterion 61): the
 * issue's summary and body, and the comment posted on an issue a report
 * duplicates.
 *
 * Everything that came from the reporter or the model is redacted here,
 * always, whatever `redaction.at_rest` says: the message, the page (its
 * path only), the metadata values, the host's facts, the summary and the
 * reasoning. Customer text goes in `verbatim` blocks, which no renderer
 * interprets. The reporter appears as `tracker.include_reporter` says
 * (criterion 72), read at filing time and never stored.
 */
final readonly class IssueBodyBuilder
{
    public const string NONE = 'none';

    public const string PSEUDONYMOUS = 'pseudonymous';

    public const string IDENTITY = 'identity';

    public function __construct(
        private Redactor $redactor,
        private Heckler $heckler,
        private Pseudonym $pseudonym,
        private Repository $config,
    ) {}

    /**
     * The issue's one-line summary: the decision's, redacted, or the start
     * of the redacted message when it has none.
     */
    public function summary(ReportModel $report, TriageDecision $decision): string
    {
        $summary = Str::squish($this->redact($decision->summary, 'summary'));

        return $summary !== '' ? $summary : Str::limit(Str::squish($this->message($report)), TriageDecision::FALLBACK_SUMMARY_LENGTH);
    }

    /**
     * The body of a new issue: the report, its context, the triage and
     * the notes (a possibly related issue, the attachments).
     *
     * @param  list<string>  $notes  lines that end the body, such as "2 attachment(s) in the feedback inbox"
     *
     * @throws PseudonymKeyMissingException
     */
    public function issue(ReportModel $report, TriageDecision $decision, ?string $possiblyRelated = null, array $notes = []): IssueBody
    {
        $body = IssueBody::make()
            ->heading('Report')
            ->verbatim($this->message($report))
            ->heading('Context')
            ->facts($this->facts($report))
            ->heading('Triage')
            ->facts($this->triage($decision));

        $reasoning = trim($this->redact($decision->reasoning, 'reasoning'));

        if ($reasoning !== '') {
            $body = $body->paragraph($reasoning);
        }

        if ($possiblyRelated !== null) {
            $body = $body->paragraph('Possibly related: '.$possiblyRelated);
        }

        foreach ($notes as $note) {
            $body = $body->paragraph($note);
        }

        return $body;
    }

    /**
     * The comment posted on the open issue a report duplicates.
     *
     * @throws PseudonymKeyMissingException
     */
    public function comment(ReportModel $report, TriageDecision $decision): IssueBody
    {
        $triage = array_map(fn (?string $value): string => $value ?? '—', $this->triage($decision));

        return IssueBody::make()
            ->heading('Reported again')
            ->verbatim($this->message($report))
            ->facts($this->facts($report))
            ->paragraph("Triage: type {$triage['Type']}, sentiment {$triage['Sentiment']}, priority {$triage['Priority']}.");
    }

    /**
     * Reference, Type, Reporter, Organization, Surface, Server, Page,
     * Client, Submitted, each metadata pair, then the host's facts.
     *
     * @return array<string, ?string>
     *
     * @throws PseudonymKeyMissingException
     */
    public function facts(ReportModel $report): array
    {
        $facts = ['Reference' => $report->reference, 'Type' => $report->type];

        $mode = $this->config->get('heckler.tracker.include_reporter', self::PSEUDONYMOUS);
        $reporter = null;

        if ($mode !== self::NONE || (bool) $this->config->get('heckler.tracker.include_organization', true)) {
            $reporter = $this->reporter($report);
        }

        if ($mode === self::PSEUDONYMOUS) {
            $facts['Reporter'] = $this->pseudonym->for($report->user_type, $report->user_id);
        } elseif ($mode === self::IDENTITY) {
            $facts['Reporter'] = $this->identity($reporter);
        }

        if ((bool) $this->config->get('heckler.tracker.include_organization', true)) {
            $facts['Organization'] = $reporter === null ? null : $this->heckler->organizationFor($reporter)?->name;
        }

        $page = TriageReportAction::pagePath($report->page);

        $facts += [
            'Surface' => $report->surface,
            'Server' => $report->server,
            'Page' => $page === null ? null : $this->redact($page, 'page'),
            'Client' => $report->user_agent,
            'Submitted' => $report->submitted_at?->toIso8601String(),
        ];

        foreach ($report->metadata ?? [] as $key => $value) {
            $facts += [(string) $key => $this->redact((string) $value, 'metadata.'.$key)];
        }

        foreach ($this->heckler->facts($report) as $label => $value) {
            $facts += [$label => $value === null ? null : $this->redact($value, 'facts.'.$label)];
        }

        return $facts;
    }

    /**
     * @return array{Type: ?string, Sentiment: ?string, Priority: ?string}
     */
    private function triage(TriageDecision $decision): array
    {
        return ['Type' => $decision->type, 'Sentiment' => $decision->sentiment, 'Priority' => $decision->priority];
    }

    private function message(ReportModel $report): string
    {
        return $this->redact($report->message, 'message');
    }

    private function redact(string $text, string $field): string
    {
        return $text === '' ? '' : $this->redactor->redact($text, $field)->text;
    }

    /**
     * The reporter's attributes named in `heckler.reporter.attributes`;
     * null ("—") when the user is gone.
     */
    private function identity(?Authenticatable $reporter): ?string
    {
        if (! $reporter instanceof Model) {
            return null;
        }

        $attributes = $this->config->get('heckler.reporter.attributes', ['name', 'email']);
        $values = [];

        foreach (is_array($attributes) ? $attributes : [] as $attribute) {
            $value = is_string($attribute) ? $reporter->getAttribute($attribute) : null;

            if (is_scalar($value) && trim((string) $value) !== '') {
                $values[] = trim((string) $value);
            }
        }

        return $values === [] ? null : implode(', ', $values);
    }

    /**
     * The user who sent the report, read now; null when they are gone or
     * are not an Eloquent model.
     */
    private function reporter(ReportModel $report): ?Authenticatable
    {
        $class = Relation::getMorphedModel($report->user_type) ?? $report->user_type;

        if (! is_a($class, Model::class, true)) {
            return null;
        }

        $user = $class::query()->find($report->user_id);

        return $user instanceof Authenticatable ? $user : null;
    }
}
