<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage\Data;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * What triage advises for one report, after the output guard (criterion
 * 42): new or a duplicate of an open issue, the type, sentiment, priority,
 * a spam or abuse flag, a one-line summary and the reasoning.
 *
 * It only advises. It holds no write target, label, assignee, project or
 * link type, so nothing the model writes can choose where a report goes;
 * the issue keys it holds are ones the search returned.
 *
 * The values are plain strings, checked against the fixed lists below:
 * Triage may not import the Report domain's enums, so the report maps them
 * (`Sentiment`, `Priority`, `Flag`, `TriageOutcome`), and `flag` `none` is
 * no flag.
 */
final readonly class TriageDecision
{
    public const string NEW = 'new';

    public const string DUPLICATE = 'duplicate';

    /** @var list<string> */
    public const array OUTCOMES = [self::NEW, self::DUPLICATE];

    /** @var list<string> */
    public const array SENTIMENTS = ['negative', 'neutral', 'positive'];

    public const string DEFAULT_PRIORITY = 'normal';

    /** @var list<string> */
    public const array PRIORITIES = ['low', self::DEFAULT_PRIORITY, 'high', 'urgent'];

    public const string NO_FLAG = 'none';

    /** @var list<string> */
    public const array FLAGS = [self::NO_FLAG, 'spam', 'abuse'];

    public const int SUMMARY_MAX_LENGTH = 120;

    public const int REASONING_MAX_LENGTH = 1000;

    /**
     * The length of a summary taken from the message itself.
     */
    public const int FALLBACK_SUMMARY_LENGTH = 100;

    /**
     * @param  string  $outcome  `new` or `duplicate`
     * @param  string|null  $duplicateOf  The open issue a duplicate repeats; set only for `duplicate`.
     * @param  string|null  $relatedTo  An open issue a new report is close to; never beside a duplicate.
     * @param  string|null  $type  The suggested type key; null when untriaged.
     * @param  string|null  $sentiment  One of SENTIMENTS, or null.
     * @param  string|null  $priority  One of PRIORITIES; null when untriaged.
     * @param  string  $flag  One of FLAGS; `none` is no flag.
     * @param  bool  $triaged  False for the decision used when triage did not run.
     *
     * @throws InvalidArgumentException for a value outside its list, or keys that contradict the outcome
     */
    public function __construct(
        public string $outcome = self::NEW,
        public ?string $duplicateOf = null,
        public ?string $relatedTo = null,
        public ?string $type = null,
        public ?string $sentiment = null,
        public ?string $priority = null,
        public string $flag = self::NO_FLAG,
        public string $summary = '',
        public string $reasoning = '',
        public bool $triaged = true,
    ) {
        self::assertOneOf('outcome', $outcome, self::OUTCOMES);
        self::assertOneOf('flag', $flag, self::FLAGS);

        if ($sentiment !== null) {
            self::assertOneOf('sentiment', $sentiment, self::SENTIMENTS);
        }

        if ($priority !== null) {
            self::assertOneOf('priority', $priority, self::PRIORITIES);
        }

        if (($outcome === self::DUPLICATE) !== ($duplicateOf !== null)) {
            throw new InvalidArgumentException('A duplicate decision needs the key it duplicates, and only a duplicate may have one.');
        }

        if ($duplicateOf !== null && $relatedTo !== null) {
            throw new InvalidArgumentException('A duplicate decision has no related key.');
        }
    }

    /**
     * The output guard: the agent's structured answer made safe to act on.
     *
     * Unknown values fall back (type to the reporter's, sentiment to none,
     * priority to `normal`, flag to `none`); an issue key is kept only when
     * the search returned it; the summary is squished and clamped, or taken
     * from the redacted message when empty; the reasoning is clamped. Every
     * other field of the answer is dropped.
     *
     * @param  array<array-key, mixed>  $output
     * @param  list<string>  $candidateKeys  The keys the search returned in this run.
     * @param  list<string>  $types  The configured type keys.
     */
    public static function fromAgent(array $output, array $candidateKeys, array $types, string $reporterType, string $redactedMessage): self
    {
        $duplicateOf = ($output['decision'] ?? null) === self::DUPLICATE
            ? self::candidate($output['issue_key'] ?? null, $candidateKeys)
            : null;

        $summary = self::clamp(Str::squish(self::string($output['summary'] ?? null) ?? ''), self::SUMMARY_MAX_LENGTH);

        return new self(
            outcome: $duplicateOf === null ? self::NEW : self::DUPLICATE,
            duplicateOf: $duplicateOf,
            relatedTo: $duplicateOf === null ? self::candidate($output['related_issue_key'] ?? null, $candidateKeys) : null,
            type: self::oneOf($output['type'] ?? null, $types) ?? $reporterType,
            sentiment: self::oneOf($output['sentiment'] ?? null, self::SENTIMENTS),
            priority: self::oneOf($output['priority'] ?? null, self::PRIORITIES) ?? self::DEFAULT_PRIORITY,
            flag: self::oneOf($output['flag'] ?? null, self::FLAGS) ?? self::NO_FLAG,
            summary: $summary === '' ? self::fallbackSummary($redactedMessage) : $summary,
            reasoning: self::clamp(trim(self::string($output['reasoning'] ?? null) ?? ''), self::REASONING_MAX_LENGTH),
        );
    }

    /**
     * The decision used when triage did not run (off, or failed open):
     * `new`, no flag, no classification and no reasoning, summarised from
     * the (redacted) message.
     */
    public static function untriaged(string $fallbackSummary): self
    {
        return new self(summary: self::fallbackSummary($fallbackSummary), triaged: false);
    }

    /**
     * A decision as `toArray()` gives it, such as one rebuilt from a report
     * row or scripted in a test. Missing keys take the constructor's
     * defaults.
     *
     * @param  array<array-key, mixed>  $decision
     *
     * @throws InvalidArgumentException for values `new self()` refuses
     */
    public static function fromArray(array $decision): self
    {
        return new self(
            outcome: self::string($decision['outcome'] ?? null) ?? self::NEW,
            duplicateOf: self::string($decision['duplicate_of'] ?? null),
            relatedTo: self::string($decision['related_to'] ?? null),
            type: self::string($decision['type'] ?? null),
            sentiment: self::string($decision['sentiment'] ?? null),
            priority: self::string($decision['priority'] ?? null),
            flag: self::string($decision['flag'] ?? null) ?? self::NO_FLAG,
            summary: self::string($decision['summary'] ?? null) ?? '',
            reasoning: self::string($decision['reasoning'] ?? null) ?? '',
            triaged: is_bool($decision['triaged'] ?? null) ? $decision['triaged'] : true,
        );
    }

    /**
     * The same decision filed as new: an unverified duplicate, or one whose
     * issue has closed, drops both keys.
     */
    public function asNew(): self
    {
        return new self(
            type: $this->type,
            sentiment: $this->sentiment,
            priority: $this->priority,
            flag: $this->flag,
            summary: $this->summary,
            reasoning: $this->reasoning,
            triaged: $this->triaged,
        );
    }

    public function isDuplicate(): bool
    {
        return $this->outcome === self::DUPLICATE;
    }

    /**
     * Whether the report is flagged as spam or abuse, which only parks it
     * for a person to look at (criterion 43).
     */
    public function isFlagged(): bool
    {
        return $this->flag !== self::NO_FLAG;
    }

    /**
     * @return array{outcome: string, duplicate_of: string|null, related_to: string|null, type: string|null, sentiment: string|null, priority: string|null, flag: string, summary: string, reasoning: string, triaged: bool}
     */
    public function toArray(): array
    {
        return [
            'outcome' => $this->outcome,
            'duplicate_of' => $this->duplicateOf,
            'related_to' => $this->relatedTo,
            'type' => $this->type,
            'sentiment' => $this->sentiment,
            'priority' => $this->priority,
            'flag' => $this->flag,
            'summary' => $this->summary,
            'reasoning' => $this->reasoning,
            'triaged' => $this->triaged,
        ];
    }

    private static function fallbackSummary(string $message): string
    {
        return Str::limit(Str::squish($message), self::FALLBACK_SUMMARY_LENGTH);
    }

    /**
     * The candidate the key names, compared without case or surrounding
     * space, in the form the search returned it; null for any other key.
     *
     * @param  list<string>  $candidateKeys
     */
    private static function candidate(mixed $key, array $candidateKeys): ?string
    {
        $key = self::string($key);

        if ($key === null) {
            return null;
        }

        $key = strtoupper(trim($key));

        foreach ($candidateKeys as $candidate) {
            if (strtoupper(trim($candidate)) === $key) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function oneOf(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function assertOneOf(string $field, string $value, array $allowed): void
    {
        if (! in_array($value, $allowed, true)) {
            throw new InvalidArgumentException("The triage {$field} [{$value}] is not one of [".implode(', ', $allowed).'].');
        }
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function clamp(string $text, int $length): string
    {
        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length)) : $text;
    }
}
