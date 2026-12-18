<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Exceptions;

/**
 * Thrown before a tracker write while `heckler.tracker.include_reporter` is
 * `pseudonymous` and no `heckler.pseudonym_key` is set, so nothing is filed
 * without the pseudonym the host asked for.
 */
final class PseudonymKeyMissingException extends HecklerException
{
    protected int $status = 500;

    public function __construct()
    {
        parent::__construct('Set HECKLER_PSEUDONYM_KEY (heckler.pseudonym_key) to file reports with a pseudonymous reporter, or change heckler.tracker.include_reporter.');
    }
}
