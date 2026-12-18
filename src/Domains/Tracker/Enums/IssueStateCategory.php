<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Enums;

/**
 * Where an issue stands, in every tracker's terms: the union of Linear's
 * state types. Each driver maps its own states onto these (Jira: `new` is
 * unstarted, `indeterminate` started, `done` done, or cancelled when the
 * resolution is one of `tracker.jira.cancelled_resolutions`).
 */
enum IssueStateCategory: string
{
    case Triage = 'triage';
    case Backlog = 'backlog';
    case Unstarted = 'unstarted';
    case Started = 'started';
    case Done = 'done';
    case Cancelled = 'cancelled';

    /**
     * Whether the issue is closed, done or cancelled.
     */
    public function isClosed(): bool
    {
        return $this === self::Done || $this === self::Cancelled;
    }
}
