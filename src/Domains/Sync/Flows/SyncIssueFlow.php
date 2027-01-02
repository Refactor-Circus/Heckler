<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Sync\Flows;

use RefactorCircus\Heckler\Domains\Sync\Flows\Steps\SyncIssueStep;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\ReceivesWebhooks;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Impex\Domains\Flow\Support\Flow;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * `heckler-sync-issue`: what a signed tracker webhook starts, through the
 * Impex channel `heckler.{driver}` (criteria 63, 65).
 *
 * It reads only the issue and the event type from the payload, through the
 * driver's parser, and runs one step, SyncIssueStep, which re-reads the
 * issue with `Tracker::find()`. That step is tried once, so a delivery
 * costs at most one `find()` (criterion 68); an issue the step could not
 * read (a rate limit, an outage) is caught up by `heckler:sync`. A payload
 * that names no issue key ends the run with nothing done, as does any while
 * the `sync-webhooks` feature is off.
 */
final class SyncIssueFlow extends Flow
{
    public const string SLUG = 'heckler-sync-issue';

    public function __construct(
        private readonly TrackerManager $trackers,
    ) {}

    /**
     * @param  array<array-key, mixed>  $payload  the webhook's decoded body
     * @return array{event: string|null, issue: string|null, synced: bool}
     */
    public function handle(array $payload = []): array
    {
        if (! app(PackageRegistry::class)->get('heckler')->active('sync-webhooks')) {
            return ['event' => null, 'issue' => null, 'synced' => false];
        }

        $tracker = $this->trackers->driver();

        if (! $tracker instanceof ReceivesWebhooks || ! $tracker->supports(TrackerCapability::ReceivesWebhooks)) {
            return ['event' => null, 'issue' => null, 'synced' => false];
        }

        $event = $tracker->parseWebhook($payload);

        if ($event?->issueKey === null) {
            return ['event' => $event?->event, 'issue' => null, 'synced' => false];
        }

        $this->action(SyncIssueStep::class, $tracker->name(), $event->issueKey)->tries(1)->run();

        return ['event' => $event->event, 'issue' => $event->issueKey, 'synced' => true];
    }
}
