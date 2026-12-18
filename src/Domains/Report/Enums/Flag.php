<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Enums;

/**
 * Why triage parked a report for a person to look at. A flag never files,
 * dismisses or deletes anything by itself.
 */
enum Flag: string
{
    case Spam = 'spam';
    case Abuse = 'abuse';
}
