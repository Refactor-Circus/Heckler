<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Values;

/**
 * The one place a tracker files into: a Jira project, a Linear team, a
 * GitHub repository. It comes from config only, never from a report.
 */
final readonly class TrackerTarget
{
    /**
     * @param  string  $driver  the driver's name (`jira`, `null`)
     * @param  string  $key  the display key: a project key, a team key, `owner/repo`
     * @param  string  $id  where the target lives: for Jira the cloud id, or the site when there is none
     */
    public function __construct(
        public string $driver,
        public string $key,
        public string $id,
    ) {}
}
