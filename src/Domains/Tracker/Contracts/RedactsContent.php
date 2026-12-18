<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Contracts;

use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerTargetViolationException;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;

/**
 * A tracker that can replace text Heckler wrote, for erasure: the
 * description of an issue it created, or a comment it posted. Both go
 * through the write guard, so only issues in the target are touched.
 */
interface RedactsContent
{
    /**
     * Replace the issue's description with the notice.
     *
     * @throws TrackerTargetViolationException when the issue is not in the target
     * @throws TrackerRateLimitedException
     */
    public function redactIssue(string $key, IssueBody $notice): void;

    /**
     * Replace one of the issue's comments with the notice.
     *
     * @throws TrackerTargetViolationException when the issue is not in the target
     * @throws TrackerRateLimitedException
     */
    public function redactComment(string $key, string $commentId, IssueBody $notice): void;
}
