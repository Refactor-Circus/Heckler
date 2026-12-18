<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Values;

/**
 * What a tracker webhook is about: an issue and an event type, nothing more.
 * Everything else in the payload is ignored; the issue is re-read with
 * Tracker::find().
 */
final readonly class WebhookEvent
{
    public function __construct(
        public string $event,
        public ?string $issueKey,
        public ?string $issueId,
    ) {}
}
