<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Contracts;

use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerNotConfiguredException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRequestFailedException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerTargetViolationException;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueSnapshot;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueSummary;
use RefactorCircus\Heckler\Domains\Tracker\Values\NewIssue;
use RefactorCircus\Heckler\Domains\Tracker\Values\TrackerTarget;

/**
 * An issue tracker, pinned to the one target its config names (a Jira
 * project, a Linear team, a GitHub repository). The target is never a
 * parameter, so nothing a report or a model says can move a write.
 *
 * Every method returns plain values. Every vendor error surfaces as a
 * TrackerException subclass: a rate limit as TrackerRateLimitedException,
 * missing config as TrackerNotConfiguredException, anything else as
 * TrackerRequestFailedException.
 *
 * Optional abilities are separate interfaces (LinksIssues,
 * UploadsAttachments, ReceivesWebhooks, NativeIdempotency, MapsPriority,
 * RedactsContent), each named by a TrackerCapability; ask supports() first.
 *
 * @throws TrackerRateLimitedException
 * @throws TrackerNotConfiguredException
 * @throws TrackerRequestFailedException
 */
interface Tracker
{
    /**
     * The driver's name: `jira`, `linear`, `github`, `null`.
     */
    public function name(): string;

    public function target(): TrackerTarget;

    /**
     * Open issues in the target matching the terms, newest first, at most
     * $limit. Empty terms find nothing, without a request.
     *
     * @return list<IssueSummary>
     */
    public function searchOpen(string $terms, int $limit): array;

    /**
     * The issue, or null when it is absent, the key is malformed or the
     * issue is outside the target (moved, or another project's).
     */
    public function find(string $key): ?IssueSnapshot;

    /**
     * The issue created earlier for this idempotency key, or null.
     */
    public function findByIdempotencyKey(string $key): ?IssueSnapshot;

    public function create(NewIssue $issue): IssueSnapshot;

    /**
     * Comment on an issue in the target, returning the vendor's comment id.
     *
     * @throws TrackerTargetViolationException when the issue is not in the target
     */
    public function comment(string $key, IssueBody $body): string;

    public function supports(TrackerCapability $capability): bool;
}
