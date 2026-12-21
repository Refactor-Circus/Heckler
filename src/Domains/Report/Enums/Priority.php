<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Enums;

/**
 * How urgent a report is, as triage or a reviewer sets it. The tracker
 * driver maps it to its own priorities (`tracker.{driver}.priority_map`).
 */
enum Priority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';
}
