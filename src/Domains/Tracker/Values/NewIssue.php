<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Values;

/**
 * An issue to create in the target. The project, assignee and link type
 * come from the driver's config, never from here. The driver adds its
 * configured labels and the idempotency label to `labels`, which the caller
 * also takes from config only, never from report or model text.
 */
final readonly class NewIssue
{
    /**
     * @param  string|null  $trackerType  the tracker's issue type (a Jira issue type name); null uses the driver's default
     * @param  list<string>  $labels  labels added to the driver's configured ones
     * @param  string|null  $priority  Heckler's priority (`low`, `normal`, `high`, `urgent`); a driver with MapsPriority maps it, the rest ignore it
     * @param  string  $idempotencyKey  the report's idempotency key, so a retried create is found instead of repeated
     */
    public function __construct(
        public string $summary,
        public IssueBody $body,
        public ?string $trackerType,
        public array $labels,
        public ?string $priority,
        public string $idempotencyKey,
    ) {}
}
