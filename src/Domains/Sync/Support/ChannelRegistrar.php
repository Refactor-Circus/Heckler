<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Sync\Support;

use Illuminate\Contracts\Config\Repository as Config;
use RefactorCircus\Heckler\Domains\Sync\Flows\SyncIssueFlow;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\ReceivesWebhooks;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerException;
use RefactorCircus\Heckler\Domains\Tracker\Services\TrackerManager;
use RefactorCircus\Keystone\Features\Features;

/**
 * Merges the inbound Impex channel `heckler.{driver}` into `impex.channels`
 * when the domain boots (criterion 63), the pattern Spotlight's
 * DestinationRegistry::registerChannels() set, so `config:cache` keeps it.
 *
 * It does so only while `heckler.impex.enabled` and
 * `heckler.sync.webhooks.enabled` are on and the configured driver supports
 * ReceivesWebhooks. A channel of the same name the host defined is left
 * alone, and one stored in Impex at runtime wins over both, as Impex
 * resolves channels. The channel is built from the driver's webhook
 * getters, never from vendor config keys:
 *
 * - `signing_secret` and `credentials.secrets`: the current and previous
 *   webhook secrets (rotation); with none, the validator fails closed;
 * - `signature_validator`: the driver's Impex SignatureValidator;
 * - `idempotency_header`: the driver's delivery id, which Impex dedupes on;
 * - `store_headers`: the delivery id and event type headers only;
 * - `body_policy`: `heckler.sync.webhooks.body_policy`;
 * - `flow`: `heckler-sync-issue`.
 *
 * Bound as a singleton: it remembers what it merged, so registering again
 * (a host's boot, a test) replaces its own channel and never a host's.
 * Nothing here throws while Heckler boots: an unknown driver registers no
 * channel.
 */
final class ChannelRegistrar
{
    public const string CHANNEL_PREFIX = 'heckler.';

    private const string DEFAULT_BODY_POLICY = 'failures';

    /**
     * The definitions this registrar last merged, by channel name.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $registered = [];

    public function __construct(
        private readonly Config $config,
        private readonly TrackerManager $trackers,
    ) {}

    public function register(): void
    {
        $existing = $this->config->get('impex.channels', []);
        $existing = is_array($existing) ? $existing : [];

        foreach ($this->registered as $name => $definition) {
            if (($existing[$name] ?? null) === $definition) {
                unset($existing[$name]);
            }
        }

        $channels = $this->channels();
        $this->registered = array_diff_key($channels, $existing);

        $this->config->set('impex.channels', [...$this->registered, ...$existing]);
    }

    /**
     * The channel name for a driver.
     */
    public static function channelName(string $driver): string
    {
        return self::CHANNEL_PREFIX.$driver;
    }

    /**
     * The channel Heckler would register now, by name: none while a switch
     * is off or the driver cannot receive webhooks. With Pennant the flag may
     * change later, so the channel is there and SyncIssueFlow asks the flag.
     *
     * @return array<string, array<string, mixed>>
     */
    public function channels(): array
    {
        if (! $this->enabled('heckler.impex.enabled') || ! app(Features::class)->registers('heckler.sync-webhooks')) {
            return [];
        }

        $tracker = $this->tracker();

        if (! $tracker instanceof ReceivesWebhooks || ! $tracker->supports(TrackerCapability::ReceivesWebhooks)) {
            return [];
        }

        $policy = $this->config->get('heckler.sync.webhooks.body_policy', self::DEFAULT_BODY_POLICY);

        return [self::channelName($tracker->name()) => [
            'direction' => 'inbound',
            'signing_secret' => $tracker->webhookSecret(),
            'credentials' => ['secrets' => $tracker->previousWebhookSecrets()],
            'signature_validator' => $tracker->signatureValidator(),
            'idempotency_header' => $tracker->deliveryHeader(),
            'store_headers' => $tracker->webhookHeaders(),
            'body_policy' => is_string($policy) ? $policy : self::DEFAULT_BODY_POLICY,
            'flow' => SyncIssueFlow::SLUG,
        ]];
    }

    private function tracker(): ?Tracker
    {
        try {
            return $this->trackers->driver();
        } catch (TrackerException) {
            return null;
        }
    }

    private function enabled(string $key): bool
    {
        return filter_var($this->config->get($key, true), FILTER_VALIDATE_BOOLEAN);
    }
}
