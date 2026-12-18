<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Enums;

/**
 * What a reporter is told about their report. It is derived from the
 * pipeline status and the issue's state (PublicStatusResolver), never
 * typed in.
 */
enum PublicStatus: string
{
    case Received = 'received';
    case UnderReview = 'under_review';
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Closed = 'closed';
}
