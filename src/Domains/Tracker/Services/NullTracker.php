<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Services;

use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerNotConfiguredException;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueSnapshot;
use RefactorCircus\Heckler\Domains\Tracker\Values\NewIssue;
use RefactorCircus\Heckler\Domains\Tracker\Values\TrackerTarget;

/**
 * No tracker: the inbox is the product. It finds nothing, supports nothing
 * and refuses to write; the pipeline never asks it to.
 */
final class NullTracker implements Tracker
{
    public const string NAME = 'null';

    public function name(): string
    {
        return self::NAME;
    }

    public function target(): TrackerTarget
    {
        return new TrackerTarget(self::NAME, '', '');
    }

    public function searchOpen(string $terms, int $limit): array
    {
        return [];
    }

    public function find(string $key): ?IssueSnapshot
    {
        return null;
    }

    public function findByIdempotencyKey(string $key): ?IssueSnapshot
    {
        return null;
    }

    public function create(NewIssue $issue): IssueSnapshot
    {
        throw TrackerNotConfiguredException::noTracker('create an issue');
    }

    public function comment(string $key, IssueBody $body): string
    {
        throw TrackerNotConfiguredException::noTracker('comment on an issue');
    }

    public function supports(TrackerCapability $capability): bool
    {
        return false;
    }
}
