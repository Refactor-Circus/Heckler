<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Exceptions;

use RefactorCircus\Heckler\Exceptions\HecklerException;

/**
 * Feedback cannot be sent right now: Heckler, its `feedback` or `submit`
 * switch, or `heckler.submissions.enabled` is off for this user. The JSON
 * API answers 403 with this message, an MCP tool with it as its error.
 */
final class SubmissionsClosedException extends HecklerException
{
    protected int $status = 403;

    public static function make(): self
    {
        return new self('Sending feedback is turned off right now.');
    }
}
