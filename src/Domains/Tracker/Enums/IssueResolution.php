<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Enums;

/**
 * Why a closed issue was closed.
 */
enum IssueResolution: string
{
    case Completed = 'completed';
    case NotPlanned = 'not_planned';
    case Duplicate = 'duplicate';
}
