<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Enums;

/**
 * Where a report is in the pipeline. `canTransitionTo()` is the single
 * source of the allowed moves: the model refuses any other status change,
 * and `ReportModel::claim()` checks it before its conditional update.
 */
enum ReportStatus: string
{
    case Received = 'received';
    case Triaging = 'triaging';
    case AwaitingReview = 'awaiting_review';
    case Flagged = 'flagged';
    case Filing = 'filing';
    case Filed = 'filed';
    case Deferred = 'deferred';
    case Failed = 'failed';
    case Dismissed = 'dismissed';
    case Resolved = 'resolved';

    /**
     * The statuses this one may move to.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Received => [self::Triaging, self::Dismissed],
            // `received`: released after a rate limit; `filed`: an inbox-only type.
            self::Triaging => [self::AwaitingReview, self::Filing, self::Flagged, self::Deferred, self::Failed, self::Received, self::Filed],
            self::AwaitingReview, self::Flagged => [self::Filing, self::Dismissed],
            // `awaiting_review`: released after a rate limit.
            self::Filing => [self::Filed, self::Failed, self::Deferred, self::AwaitingReview],
            self::Deferred, self::Failed => [self::Triaging, self::Filing, self::Dismissed],
            self::Filed => [self::Resolved],
            // The issue reopened.
            self::Resolved => [self::Filed],
            self::Dismissed => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->transitions(), true);
    }

    /**
     * Nothing leaves it: `dismissed`.
     */
    public function isTerminal(): bool
    {
        return $this->transitions() === [];
    }

    /**
     * The report reached the tracker, or rests in the inbox as if it had:
     * `filed` and `resolved`.
     */
    public function isFiled(): bool
    {
        return $this === self::Filed || $this === self::Resolved;
    }

    /**
     * A job holds the report: `triaging` and `filing`.
     */
    public function isInFlight(): bool
    {
        return $this === self::Triaging || $this === self::Filing;
    }

    /**
     * Statuses a person or the pipeline still has to act on, which count
     * towards `sla.review_hours` (`overdue`).
     *
     * @return list<self>
     */
    public static function awaitingAction(): array
    {
        return [self::Received, self::AwaitingReview, self::Flagged, self::Deferred, self::Failed];
    }

    /**
     * Statuses a report rests in once the pipeline is done with it, which
     * `retention.days` prunes.
     *
     * @return list<self>
     */
    public static function resting(): array
    {
        return [self::Dismissed, self::Resolved, self::Filed];
    }

    /**
     * Statuses an admin may approve from.
     *
     * @return list<self>
     */
    public static function approvable(): array
    {
        return [self::AwaitingReview, self::Flagged, self::Deferred, self::Failed];
    }

    /**
     * The values of the given statuses, for queries.
     *
     * @param  list<self>  $statuses
     * @return list<string>
     */
    public static function values(array $statuses): array
    {
        return array_map(fn (self $status): string => $status->value, $statuses);
    }
}
