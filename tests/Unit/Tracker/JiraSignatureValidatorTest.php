<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira\JiraSignatureValidator;
use RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira\JiraWebhookParser;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;

/*
 * Jira webhook signatures (criterion 64): `X-Hub-Signature: sha256={hex}`,
 * HMAC-SHA256 of the raw body, any current or previous secret, closed with
 * none.
 */

const JIRA_BODY = '{"webhookEvent":"jira:issue_updated","issue":{"id":"10001","key":"FB-1"}}';

function jiraWebhook(?string $signature): Request
{
    $request = Request::create('/impex/channels/heckler.jira', 'POST', content: JIRA_BODY);

    if ($signature !== null) {
        $request->headers->set('X-Hub-Signature', $signature);
    }

    return $request;
}

/**
 * @param  list<string>  $previous
 */
function jiraChannel(?string $secret, array $previous = []): ChannelConfig
{
    return new ChannelConfig('heckler.jira', signingSecret: $secret, credentials: ['secrets' => $previous]);
}

it('accepts a valid signature', function (): void {
    $signature = 'sha256='.hash_hmac('sha256', JIRA_BODY, 'current');

    expect((new JiraSignatureValidator)->isValid(jiraWebhook($signature), jiraChannel('current')))->toBeTrue()
        ->and((new JiraSignatureValidator)->isValid(jiraWebhook(strtoupper($signature)), jiraChannel('current')))->toBeTrue();
});

it('refuses a bad, missing or malformed signature', function (?string $signature): void {
    expect((new JiraSignatureValidator)->isValid(jiraWebhook($signature), jiraChannel('current')))->toBeFalse();
})->with([
    'wrong secret' => ['sha256='.hash_hmac('sha256', JIRA_BODY, 'wrong')],
    'another body' => ['sha256='.hash_hmac('sha256', JIRA_BODY.' ', 'current')],
    'missing' => [null],
    'empty' => [''],
    'no method' => [hash_hmac('sha256', JIRA_BODY, 'current')],
    'not hex' => ['sha256=not-hex'],
]);

it('refuses any method but sha256', function (string $method, string $algorithm): void {
    $signature = $method.'='.hash_hmac($algorithm, JIRA_BODY, 'current');

    expect((new JiraSignatureValidator)->isValid(jiraWebhook($signature), jiraChannel('current')))->toBeFalse();
})->with([
    'sha1' => ['sha1', 'sha1'],
    'sha512' => ['sha512', 'sha512'],
    'sha256 digest under another name' => ['hmac', 'sha256'],
]);

it('fails closed with no secret', function (): void {
    $signature = 'sha256='.hash_hmac('sha256', JIRA_BODY, '');

    expect((new JiraSignatureValidator)->isValid(jiraWebhook($signature), jiraChannel(null)))->toBeFalse()
        ->and((new JiraSignatureValidator)->isValid(jiraWebhook($signature), jiraChannel('')))->toBeFalse();
});

it('accepts a previous secret while one is rotated', function (): void {
    $signature = 'sha256='.hash_hmac('sha256', JIRA_BODY, 'old');

    expect((new JiraSignatureValidator)->isValid(jiraWebhook($signature), jiraChannel('new', ['old'])))->toBeTrue()
        ->and((new JiraSignatureValidator)->isValid(jiraWebhook($signature), jiraChannel('new')))->toBeFalse();
});

it('reads only the issue and the event from a payload', function (): void {
    /** @var array<string, mixed> $payload */
    $payload = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Jira/webhook-issue-updated.json'), true);

    $event = JiraWebhookParser::parse($payload);

    expect($event)->not->toBeNull()
        ->and($event?->event)->toBe('jira:issue_updated')
        ->and($event?->issueKey)->toBe('FB-1')
        ->and($event?->issueId)->toBe('10001');
});

it('finds no issue in a payload without a valid one', function (array $payload): void {
    expect(JiraWebhookParser::parse($payload))->toBeNull();
})->with([
    'no issue' => [['webhookEvent' => 'jira:issue_updated']],
    'issue not an object' => [['issue' => 'FB-1']],
    'malformed key and id' => [['issue' => ['key' => 'fb-1; drop', 'id' => 'x']]],
]);

it('keeps a valid id when the key is malformed, and names an odd event unknown', function (): void {
    $event = JiraWebhookParser::parse(['webhookEvent' => '<script>', 'issue' => ['key' => 'nope', 'id' => 10001]]);

    expect($event?->issueKey)->toBeNull()
        ->and($event?->issueId)->toBe('10001')
        ->and($event?->event)->toBe('unknown');
});
