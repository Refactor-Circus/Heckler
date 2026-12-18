<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Enums;

/**
 * Whether a report became a new issue or joined an existing one.
 */
enum TriageOutcome: string
{
    case New = 'new';
    case Duplicate = 'duplicate';
}
