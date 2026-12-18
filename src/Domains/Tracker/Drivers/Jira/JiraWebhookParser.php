<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira;

use RefactorCircus\Heckler\Domains\Tracker\Values\WebhookEvent;

/**
 * Reads the only two things Heckler takes from a Jira webhook: which issue
 * (its key or id) and which event (`jira:issue_updated`). Status, project,
 * text and everything else in the payload are ignored, because a webhook is
 * a hint to re-read the issue, never its truth.
 */
final class JiraWebhookParser
{
    /**
     * @param  array<array-key, mixed>  $payload
     */
    public static function parse(array $payload): ?WebhookEvent
    {
        $issue = $payload['issue'] ?? null;

        if (! is_array($issue)) {
            return null;
        }

        $key = $issue['key'] ?? null;
        $key = is_string($key) && preg_match(JiraTracker::KEY_PATTERN, $key) === 1 ? $key : null;

        $id = $issue['id'] ?? null;
        $id = (is_string($id) || is_int($id)) && preg_match('/^\d+$/', (string) $id) === 1 ? (string) $id : null;

        if ($key === null && $id === null) {
            return null;
        }

        $event = $payload['webhookEvent'] ?? null;

        return new WebhookEvent(
            is_string($event) && preg_match('/^[A-Za-z0-9:_.-]{1,100}$/', $event) === 1 ? $event : 'unknown',
            $key,
            $id,
        );
    }
}
