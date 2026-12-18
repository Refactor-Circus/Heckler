<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Sync\Flows\SyncIssueFlow;
use RefactorCircus\Heckler\Domains\Sync\Support\ChannelRegistrar;
use RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira\JiraSignatureValidator;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Facades\Heckler;
use RefactorCircus\Impex\Domains\Channel\Services\ChannelRegistry;
use RefactorCircus\Impex\Domains\Flow\Services\FlowRegistry;

/*
 * The inbound channel and the flow (criteria 63, 85): merged into
 * `impex.channels` at boot, so `config:cache` keeps them, behind the
 * switches, and never over a host's channel of the same name.
 */

uses(RebootsWithConfig::class);

/**
 * @return array<string, mixed>
 */
function jiraWebhookConfig(array $overrides = []): array
{
    return [
        'heckler.tracker.driver' => 'jira',
        'heckler.tracker.jira.webhook.secret' => 'current-secret',
        'heckler.tracker.jira.webhook.previous_secrets' => ['previous-secret'],
        ...$overrides,
    ];
}

it('merges the heckler.jira inbound channel into impex.channels at boot, built from the driver', function (): void {
    $this->rebootWith(jiraWebhookConfig(['heckler.sync.webhooks.body_policy' => 'none']));

    expect(config('impex.channels')['heckler.jira'])->toBe([
        'direction' => 'inbound',
        'signing_secret' => 'current-secret',
        'credentials' => ['secrets' => ['previous-secret']],
        'signature_validator' => JiraSignatureValidator::class,
        'idempotency_header' => 'X-Atlassian-Webhook-Identifier',
        'store_headers' => ['X-Atlassian-Webhook-Identifier'],
        'body_policy' => 'none',
        'flow' => SyncIssueFlow::SLUG,
    ]);

    $channel = app(ChannelRegistry::class)->get('heckler.jira');

    expect($channel->secrets())->toBe(['current-secret', 'previous-secret'])
        ->and($channel->bodyPolicy->value)->toBe('none')
        ->and($channel->flow)->toBe('heckler-sync-issue');
});

it('defaults the body policy to failures', function (): void {
    $this->rebootWith(jiraWebhookConfig());

    expect(config('impex.channels')['heckler.jira']['body_policy'])->toBe('failures');
});

it('leaves a channel of the same name the host defined alone', function (): void {
    $host = ['signing_secret' => 'host-secret', 'flow' => 'host-flow'];

    $this->rebootWith(jiraWebhookConfig(['impex.channels' => ['heckler.jira' => $host, 'supplier-feed' => ['flow' => 'x']]]));

    expect(config('impex.channels'))->toBe(['heckler.jira' => $host, 'supplier-feed' => ['flow' => 'x']]);

    app(ChannelRegistrar::class)->register();

    expect(config('impex.channels')['heckler.jira'])->toBe($host);
});

it('registers no channel while a switch is off or the driver receives no webhooks', function (array $config): void {
    $this->rebootWith($config);

    expect(config('impex.channels'))->not->toHaveKey('heckler.jira')->not->toHaveKey('heckler.null');
})->with([
    'impex off' => [jiraWebhookConfig(['heckler.impex.enabled' => false])],
    'webhooks off' => [jiraWebhookConfig(['heckler.sync.webhooks.enabled' => false])],
    'the null driver' => [['heckler.tracker.driver' => 'null']],
    'an unknown driver' => [['heckler.tracker.driver' => 'nope']],
]);

it('replaces its own channel when registered again, as after a secret rotation', function (): void {
    $this->rebootWith(jiraWebhookConfig());

    config(['heckler.tracker.jira.webhook.secret' => 'rotated-secret', 'heckler.tracker.jira.webhook.previous_secrets' => ['current-secret']]);
    app(ChannelRegistrar::class)->register();

    expect(config('impex.channels')['heckler.jira'])
        ->signing_secret->toBe('rotated-secret')
        ->credentials->toBe(['secrets' => ['current-secret']]);
});

it('names the channel after the driver and drops it when the driver can no longer receive webhooks', function (): void {
    $this->rebootWith(jiraWebhookConfig());

    Heckler::fakeTracker([TrackerCapability::ReceivesWebhooks], 'acme')->withWebhookSecret('acme-secret');
    app(ChannelRegistrar::class)->register();

    expect(config('impex.channels'))->toHaveKey('heckler.acme')->not->toHaveKey('heckler.jira')
        ->and(config('impex.channels')['heckler.acme']['signing_secret'])->toBe('acme-secret');

    Heckler::fakeTracker([], 'acme');
    app(ChannelRegistrar::class)->register();

    expect(config('impex.channels'))->not->toHaveKey('heckler.acme');
});

it('registers the heckler-sync-issue flow behind heckler.impex.enabled', function (): void {
    expect(app(FlowRegistry::class)->class(SyncIssueFlow::SLUG))->toBe(SyncIssueFlow::class);

    $this->rebootWith(['heckler.impex.enabled' => false]);

    expect(app(FlowRegistry::class)->has(SyncIssueFlow::SLUG))->toBeFalse();
});
