<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Exceptions;

use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Exceptions\HecklerException;

/**
 * Code tried to move a report between two statuses that
 * `ReportStatus::canTransitionTo()` does not allow. A bug, not a user
 * error: actions check the status first and answer with a validation
 * error keyed `report`.
 */
final class InvalidStatusTransitionException extends HecklerException
{
    protected int $status = 500;

    public static function between(ReportStatus $from, ReportStatus $to): self
    {
        return new self("A report cannot move from [{$from->value}] to [{$to->value}].");
    }
}
