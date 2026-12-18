<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Exceptions;

use Throwable;

/**
 * The tracker asked us to slow down. Jobs release themselves for
 * `retryAfterSeconds` instead of failing.
 */
final class TrackerRateLimitedException extends TrackerException
{
    protected int $status = 429;

    public function __construct(public readonly int $retryAfterSeconds, ?Throwable $previous = null)
    {
        parent::__construct("The issue tracker is rate limiting requests; retry after [{$retryAfterSeconds}] seconds.", 429, $previous);
    }
}
