<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Values;

use DateTimeImmutable;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueResolution;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;

/**
 * An issue's current state, read from the tracker. Only ever built from what
 * the tracker answered, never from a webhook payload.
 */
final readonly class IssueSnapshot
{
    /**
     * @param  string  $id  the tracker's own id of the issue
     * @param  string  $key  its key now (a moved issue answers with its new key)
     * @param  string|null  $url  where a person opens it; null when the driver has no site to link to
     * @param  string|null  $stateName  the tracker's raw state name ("In Review"), for admins only; null when unknown (just created)
     */
    public function __construct(
        public string $id,
        public string $key,
        public ?string $url,
        public IssueStateCategory $state,
        public ?IssueResolution $resolution,
        public ?string $stateName,
        public ?DateTimeImmutable $updated,
    ) {}

    public function isOpen(): bool
    {
        return ! $this->state->isClosed();
    }
}
