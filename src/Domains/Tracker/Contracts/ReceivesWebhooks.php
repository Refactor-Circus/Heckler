<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Contracts;

use RefactorCircus\Heckler\Domains\Tracker\Values\WebhookEvent;
use RefactorCircus\Impex\Domains\Channel\Contracts\SignatureValidator;

/**
 * A tracker that sends signed webhooks, which Heckler receives through an
 * Impex inbound channel named `heckler.{driver}`. A webhook is only a hint:
 * the issue it names is re-read with Tracker::find().
 */
interface ReceivesWebhooks
{
    /**
     * The Impex validator that checks the vendor's signature.
     *
     * @return class-string<SignatureValidator>
     */
    public function signatureValidator(): string;

    /**
     * The header carrying the delivery's id, which Impex dedupes on.
     */
    public function deliveryHeader(): string;

    /**
     * The headers worth keeping with a delivery: the delivery id and the
     * event type, never anything secret.
     *
     * @return list<string>
     */
    public function webhookHeaders(): array;

    /**
     * The secret deliveries are signed with, or null when none is set (and
     * every delivery is refused).
     */
    public function webhookSecret(): ?string;

    /**
     * Secrets still accepted while the current one is rotated in.
     *
     * @return list<string>
     */
    public function previousWebhookSecrets(): array;

    /**
     * The issue and event a delivery is about, or null when the payload names
     * no issue.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public function parseWebhook(array $payload): ?WebhookEvent;
}
