<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Values;

use DateTimeImmutable;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;

/**
 * An open issue found by a search, as much as triage needs to judge a
 * duplicate. The summary is the tracker's text: untrusted.
 */
final readonly class IssueSummary
{
    public function __construct(
        public string $key,
        public string $summary,
        public IssueStateCategory $state,
        public ?DateTimeImmutable $created,
    ) {}
}
