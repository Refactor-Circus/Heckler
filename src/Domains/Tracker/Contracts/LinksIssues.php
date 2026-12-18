<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Contracts;

use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerTargetViolationException;

/**
 * A tracker that can link two issues as related.
 */
interface LinksIssues
{
    /**
     * @throws TrackerTargetViolationException when either issue is not in the target
     */
    public function linkRelated(string $key, string $relatedKey): void;
}
