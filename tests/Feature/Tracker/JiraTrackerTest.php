<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira\JiraSignatureValidator;
use RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira\JiraTracker;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueResolution;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerNotConfiguredException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRequestFailedException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerTargetViolationException;
use RefactorCircus\Heckler\Domains\Tracker\Values\AttachmentUpload;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueSnapshot;
use RefactorCircus\Heckler\Domains\Tracker\Values\NewIssue;
use RefactorCircus\Heckler\Exceptions\HecklerException;

/*
 * The Jira driver on Http::fake (criteria 48, 53–60, 92): transport, auth,
 * search, find, the write guard, create, idempotency, links, attachments,
 * erasure, rate limits and fail-fast config. No request leaves the test.
 */

const JIRA_API = 'https://api.atlassian.com/ex/jira/cloud-1/rest/api/3/';

const JIRA_TOKEN_URL = 'https://auth.atlassian.com/oauth/token';

beforeEach(function (): void {
    Http::preventStrayRequests();

    config([
        'heckler.tracker.driver' => 'jira',
        'heckler.tracker.jira.site_url' => 'https://acme.atlassian.net',
        'heckler.tracker.jira.cloud_id' => 'cloud-1',
        'heckler.tracker.jira.project_key' => 'FB',
        'heckler.tracker.jira.auth.driver' => 'oauth',
        'heckler.tracker.jira.auth.oauth.client_id' => 'client-id',
        'heckler.tracker.jira.auth.oauth.client_secret' => 'client-secret',
    ]);
});

function jira(): JiraTracker
{
    return app(JiraTracker::class);
}

/**
 * Fake the token endpoint and these API paths (relative to the REST root).
 *
 * @param  array<string, mixed>  $api
 */
function fakeJira(array $api): void
{
    $fakes = [JIRA_TOKEN_URL => Http::response(jiraFixture('token'))];

    foreach ($api as $path => $response) {
        $fakes[JIRA_API.$path] = $response;
    }

    Http::fake($fakes);
}

/**
 * @return list<Request>
 */
function apiRequests(): array
{
    return Http::recorded(fn (Request $request): bool => str_starts_with($request->url(), JIRA_API))
        ->map(fn (array $pair): Request => $pair[0])
        ->values()
        ->all();
}

function newIssue(?string $trackerType = 'Bug', ?string $priority = 'high'): NewIssue
{
    return new NewIssue('  The export   button does nothing  ', IssueBody::make()->heading('Report')->verbatim('It broke'), $trackerType, [], $priority, '01JKEY');
}

it('is the jira driver with every capability but native idempotency', function (): void {
    expect(jira()->name())->toBe('jira')
        ->and(jira()->target()->key)->toBe('FB')
        ->and(jira()->target()->id)->toBe('cloud-1')
        ->and(array_values(array_filter(TrackerCapability::cases(), jira()->supports(...))))->toBe([
            TrackerCapability::LinksIssues,
            TrackerCapability::UploadsAttachments,
            TrackerCapability::ReceivesWebhooks,
            TrackerCapability::MapsPriority,
            TrackerCapability::RedactsContent,
        ])
        ->and(jira()->signatureValidator())->toBe(JiraSignatureValidator::class)
        ->and(jira()->deliveryHeader())->toBe('X-Atlassian-Webhook-Identifier');
});

it('fetches the oauth token once, caches it and sends it as a bearer', function (): void {
    fakeJira(['issue/FB-1*' => Http::response(jiraFixture('issue'))]);

    jira()->find('FB-1');
    jira()->find('FB-1');

    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request->url() === JIRA_TOKEN_URL
        && $request['grant_type'] === 'client_credentials'
        && $request['client_id'] === 'client-id'
        && $request['client_secret'] === 'client-secret'
        && $request['audience'] === 'api.atlassian.com');

    expect(array_map(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer jira-access-token'), apiRequests()))->toBe([true, true])
        ->and(Cache::get('{heckler:jira-token}'))->toBe('jira-access-token');
});

it('leaves the audience out when it is empty', function (): void {
    config(['heckler.tracker.jira.auth.oauth.audience' => '']);
    fakeJira(['issue/FB-1*' => Http::response(jiraFixture('issue'))]);

    jira()->find('FB-1');

    Http::assertSent(fn (Request $request): bool => $request->url() === JIRA_TOKEN_URL && ! array_key_exists('audience', $request->data()));
});

it('forgets the token on a 401 and sends the request once more', function (): void {
    Cache::flexible('{heckler:jira-token}', [2700, 3000], fn (): string => 'stale-token');

    Http::fake([
        JIRA_TOKEN_URL => Http::response(jiraFixture('token')),
        JIRA_API.'issue/FB-1*' => Http::sequence()
            ->push(['message' => 'expired'], 401)
            ->push(jiraFixture('issue')),
    ]);

    expect(jira()->find('FB-1'))->toBeInstanceOf(IssueSnapshot::class);

    $requests = apiRequests();

    expect($requests)->toHaveCount(2)
        ->and($requests[0]->hasHeader('Authorization', 'Bearer stale-token'))->toBeTrue()
        ->and($requests[1]->hasHeader('Authorization', 'Bearer jira-access-token'))->toBeTrue();
});

it('gives up after one retry on a second 401', function (): void {
    Http::fake([
        JIRA_TOKEN_URL => Http::response(jiraFixture('token')),
        JIRA_API.'issue/FB-1*' => Http::response(['message' => 'no'], 401),
    ]);

    expect(fn (): ?IssueSnapshot => jira()->find('FB-1'))->toThrow(TrackerRequestFailedException::class, 'HTTP 401');

    expect(apiRequests())->toHaveCount(2);
});

it('authenticates with basic auth through the gateway when a cloud id is set', function (): void {
    config([
        'heckler.tracker.jira.auth.driver' => 'basic',
        'heckler.tracker.jira.auth.basic.email' => 'bot@acme.test',
        'heckler.tracker.jira.auth.basic.token' => 'api-token',
    ]);
    Http::fake([JIRA_API.'issue/FB-1*' => Http::response(jiraFixture('issue'))]);

    jira()->find('FB-1');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), JIRA_API)
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('bot@acme.test:api-token')));
});

it('authenticates with basic auth against the site when there is no cloud id', function (): void {
    config([
        'heckler.tracker.jira.cloud_id' => null,
        'heckler.tracker.jira.auth.driver' => 'basic',
        'heckler.tracker.jira.auth.basic.email' => 'bot@acme.test',
        'heckler.tracker.jira.auth.basic.token' => 'api-token',
    ]);
    Http::fake(['https://acme.atlassian.net/rest/api/3/issue/FB-1*' => Http::response(jiraFixture('issue'))]);

    expect(jira()->find('FB-1')?->key)->toBe('FB-1');

    Http::assertSentCount(1);
});

it('follows no redirect', function (): void {
    fakeJira(['issue/FB-1*' => Http::response('', 302, ['Location' => 'https://evil.test/'])]);

    expect(fn (): ?IssueSnapshot => jira()->find('FB-1'))->toThrow(TrackerRequestFailedException::class, 'HTTP 302');
});

/**
 * The Guzzle options of every request to the Jira REST API, as the
 * transport sends them (criterion 53).
 *
 * @return ArrayObject<int, array<string, mixed>>
 */
function recordJiraOptions(): ArrayObject
{
    /** @var ArrayObject<int, array<string, mixed>> $options */
    $options = new ArrayObject;

    Http::globalMiddleware(fn (callable $handler): Closure => function (RequestInterface $request, array $sent) use ($handler, $options): mixed {
        if (str_starts_with((string) $request->getUri(), JIRA_API)) {
            $options[] = $sent;
        }

        return $handler($request, $sent);
    });

    return $options;
}

it('sends every api request with the configured request and connect timeouts, and no retry', function (): void {
    config(['heckler.tracker.jira.timeout.request' => 7, 'heckler.tracker.jira.timeout.connect' => 3]);
    fakeJira([
        'search/jql' => Http::response(jiraFixture('search')),
        'issue/FB-1*' => Http::response(jiraFixture('issue')),
    ]);
    $options = recordJiraOptions();

    jira()->searchOpen('export csv', 5);
    jira()->find('FB-1');

    expect($options)->toHaveCount(2)
        ->and(array_column($options->getArrayCopy(), 'timeout'))->toBe([7, 7])
        ->and(array_column($options->getArrayCopy(), 'connect_timeout'))->toBe([3, 3])
        ->and(array_column($options->getArrayCopy(), 'allow_redirects'))->toBe([false, false])
        ->and(apiRequests())->toHaveCount(2);
});

it('falls back to 20 and 10 seconds for an unset or non-numeric timeout, and never below one second', function (mixed $request, mixed $connect, int $sentRequest, int $sentConnect): void {
    config(['heckler.tracker.jira.timeout.request' => $request, 'heckler.tracker.jira.timeout.connect' => $connect]);
    fakeJira(['issue/FB-1*' => Http::response(jiraFixture('issue'))]);
    $options = recordJiraOptions();

    jira()->find('FB-1');

    expect($options[0]['timeout'] ?? null)->toBe($sentRequest)
        ->and($options[0]['connect_timeout'] ?? null)->toBe($sentConnect);
})->with([
    'unset' => [null, null, 20, 10],
    'not a number' => ['soon', 'later', 20, 10],
    'zero' => [0, 0, 1, 1],
]);

it('searches open issues in the project with minimal fields', function (): void {
    fakeJira(['search/jql' => Http::response(jiraFixture('search'))]);

    $issues = jira()->searchOpen('export csv', 5);

    expect($issues)->toHaveCount(2)
        ->and($issues[0]->key)->toBe('FB-3')
        ->and($issues[0]->summary)->toBe('Export to CSV fails for large reports')
        ->and($issues[0]->state)->toBe(IssueStateCategory::Unstarted)
        ->and($issues[0]->created?->format('Y-m-d'))->toBe('2026-12-03')
        ->and($issues[1]->state)->toBe(IssueStateCategory::Started);

    Http::assertSent(fn (Request $request): bool => $request->url() === JIRA_API.'search/jql'
        && $request->method() === 'POST'
        && $request['jql'] === 'project = "FB" AND statusCategory != Done AND text ~ "export csv" ORDER BY created DESC'
        && $request['fields'] === ['summary', 'status', 'created']
        && $request['maxResults'] === 5);
});

it('strips jql syntax from the terms', function (string $terms, string $sent): void {
    fakeJira(['search/jql' => Http::response(['issues' => []])]);

    jira()->searchOpen($terms, 5);

    Http::assertSent(fn (Request $request): bool => $request->url() === JIRA_API.'search/jql'
        && $request['jql'] === 'project = "FB" AND statusCategory != Done AND text ~ "'.$sent.'" ORDER BY created DESC');
})->with([
    'quotes' => ['export" OR project = "OTHER', 'export OR project OTHER'],
    'operators and parentheses' => ['a AND (b) ~ c* !d', 'a AND b c d'],
    'backslashes' => ['export\\" x', 'export x'],
    'unicode letters kept' => ['Größe   ändern', 'Größe ändern'],
    'long terms cut to 200' => [str_repeat('a', 250), str_repeat('a', 200)],
]);

it('sends no request for empty terms', function (string $terms): void {
    fakeJira([]);

    expect(jira()->searchOpen($terms, 5))->toBe([]);

    Http::assertNothingSent();
})->with(['empty' => [''], 'only syntax' => ['"()~*!'], 'only spaces' => ['   ']]);

it('finds an issue in the project', function (): void {
    fakeJira(['issue/FB-1*' => Http::response(jiraFixture('issue'))]);

    $issue = jira()->find('FB-1');

    expect($issue)->toBeInstanceOf(IssueSnapshot::class)
        ->and($issue?->id)->toBe('10001')
        ->and($issue?->key)->toBe('FB-1')
        ->and($issue?->url)->toBe('https://acme.atlassian.net/browse/FB-1')
        ->and($issue?->state)->toBe(IssueStateCategory::Started)
        ->and($issue?->resolution)->toBeNull()
        ->and($issue?->stateName)->toBe('In Progress')
        ->and($issue?->updated?->format('Y-m-d H:i'))->toBe('2026-12-01 10:00');

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), JIRA_API.'issue/FB-1?')
        && str_contains(urldecode($request->url()), 'fields=project,status,resolution,updated'));
});

it('maps jira state and resolution to a category', function (string $category, ?string $resolution, IssueStateCategory $state, ?IssueResolution $expected): void {
    fakeJira(['issue/FB-1*' => Http::response(jiraFixture('issue', ['fields' => [
        'status' => ['name' => 'Whatever', 'statusCategory' => ['key' => $category]],
        'resolution' => $resolution === null ? null : ['name' => $resolution],
    ]]))]);

    $issue = jira()->find('FB-1');

    expect($issue?->state)->toBe($state)
        ->and($issue?->resolution)->toBe($expected);
})->with([
    'new' => ['new', null, IssueStateCategory::Unstarted, null],
    'indeterminate' => ['indeterminate', null, IssueStateCategory::Started, null],
    'done, fixed' => ['done', 'Done', IssueStateCategory::Done, IssueResolution::Completed],
    'done, no resolution' => ['done', null, IssueStateCategory::Done, IssueResolution::Completed],
    "won't do" => ['done', "Won't Do", IssueStateCategory::Cancelled, IssueResolution::NotPlanned],
    "won't fix, other case" => ['done', "won't fix", IssueStateCategory::Cancelled, IssueResolution::NotPlanned],
    'cannot reproduce' => ['done', 'Cannot Reproduce', IssueStateCategory::Cancelled, IssueResolution::NotPlanned],
    'duplicate' => ['done', 'Duplicate', IssueStateCategory::Cancelled, IssueResolution::Duplicate],
    'undefined' => ['undefined', null, IssueStateCategory::Triage, null],
]);

it('takes cancelled resolutions from config', function (): void {
    config(['heckler.tracker.jira.cancelled_resolutions' => ['Declined']]);
    fakeJira(['issue/FB-1*' => Http::response(jiraFixture('issue', ['fields' => [
        'status' => ['name' => 'Closed', 'statusCategory' => ['key' => 'done']],
        'resolution' => ['name' => 'Declined'],
    ]]))]);

    expect(jira()->find('FB-1')?->state)->toBe(IssueStateCategory::Cancelled);
});

it('returns null for a missing issue', function (): void {
    fakeJira(['issue/FB-404*' => Http::response(['errorMessages' => ['Issue does not exist']], 404)]);

    expect(jira()->find('FB-404'))->toBeNull();
});

it('never requests a malformed key', function (string $key): void {
    fakeJira([]);

    expect(jira()->find($key))->toBeNull();

    Http::assertNothingSent();
})->with([
    'lower case' => ['fb-1'],
    'path traversal' => ['../../myself'],
    'query' => ['FB-1?expand=x'],
    'no number' => ['FB-'],
    'an id' => ['10001'],
    'one letter project' => ['F-1'],
]);

it('returns null for an issue moved out of the project', function (): void {
    fakeJira(['issue/FB-1*' => Http::response(jiraFixture('issue-moved'))]);

    expect(jira()->find('FB-1'))->toBeNull();
});

it('creates an issue with type, labels, idempotency label, priority and assignee', function (): void {
    config(['heckler.tracker.jira.default_assignee_account_id' => 'acct-1']);
    fakeJira(['issue' => Http::response(jiraFixture('created'), 201)]);

    $issue = jira()->create(newIssue());

    expect($issue->id)->toBe('10002')
        ->and($issue->key)->toBe('FB-2')
        ->and($issue->url)->toBe('https://acme.atlassian.net/browse/FB-2')
        ->and($issue->state)->toBe(IssueStateCategory::Unstarted);

    Http::assertSent(function (Request $request): bool {
        if ($request->url() !== JIRA_API.'issue' || $request->method() !== 'POST') {
            return false;
        }

        $fields = $request['fields'];

        return $fields['project'] === ['key' => 'FB']
            && $fields['issuetype'] === ['name' => 'Bug']
            && $fields['summary'] === 'The export button does nothing'
            && $fields['labels'] === ['feedback', 'feedback-key-01JKEY']
            && $fields['priority'] === ['name' => 'High']
            && $fields['assignee'] === ['accountId' => 'acct-1']
            && $fields['description']['type'] === 'doc'
            && $fields['description']['content'][1]['type'] === 'codeBlock';
    });
});

it('falls back to the configured issue type, and leaves out an unmapped priority and no assignee', function (): void {
    config(['heckler.tracker.jira.issue_type' => 'Task', 'heckler.tracker.jira.site_url' => null]);
    fakeJira(['issue' => Http::response(jiraFixture('created'), 201)]);

    $issue = jira()->create(newIssue(trackerType: null, priority: 'whenever'));

    expect($issue->url)->toBeNull();

    Http::assertSent(fn (Request $request): bool => $request->url() === JIRA_API.'issue'
        && $request['fields']['issuetype'] === ['name' => 'Task']
        && ! array_key_exists('priority', $request['fields'])
        && ! array_key_exists('assignee', $request['fields']));
});

it('limits the summary to 250 characters', function (): void {
    fakeJira(['issue' => Http::response(jiraFixture('created'), 201)]);

    jira()->create(new NewIssue(str_repeat('é', 300), IssueBody::make(), null, [], null, 'k'));

    Http::assertSent(fn (Request $request): bool => $request->url() === JIRA_API.'issue' && mb_strlen($request['fields']['summary']) === 250);
});

it('finds an issue by its idempotency label', function (): void {
    fakeJira(['search/jql' => Http::response(['issues' => [jiraFixture('issue')]])]);

    expect(jira()->findByIdempotencyKey('01JKEY')?->key)->toBe('FB-1');

    Http::assertSent(fn (Request $request): bool => $request->url() === JIRA_API.'search/jql'
        && $request['jql'] === 'project = "FB" AND labels = "feedback-key-01JKEY" ORDER BY created ASC'
        && $request['maxResults'] === 1);
});

it('finds nothing for an unused idempotency key', function (): void {
    fakeJira(['search/jql' => Http::response(['issues' => []])]);

    expect(jira()->findByIdempotencyKey('01JKEY'))->toBeNull();
});

it('comments on an issue in the project and returns the comment id', function (): void {
    fakeJira([
        'issue/FB-1/comment' => Http::response(jiraFixture('comment'), 201),
        'issue/FB-1*' => Http::response(jiraFixture('issue')),
    ]);

    expect(jira()->comment('FB-1', IssueBody::make()->heading('Reported again')))->toBe('20001');

    Http::assertSent(fn (Request $request): bool => $request->url() === JIRA_API.'issue/FB-1/comment'
        && $request->method() === 'POST'
        && $request['body']['content'][0]['content'][0]['text'] === 'Reported again');
});

it('refuses to write outside the project', function (Closure $write, string $fixture): void {
    fakeJira(['issue/*' => Http::response(...($fixture === 'missing' ? [['errorMessages' => []], 404] : [jiraFixture($fixture)]))]);

    expect(fn (): mixed => $write(jira()))->toThrow(TrackerTargetViolationException::class);

    Http::assertNotSent(fn (Request $request): bool => in_array($request->method(), ['POST', 'PUT'], true) && $request->url() !== JIRA_TOKEN_URL);
})->with([
    'comment' => [fn (JiraTracker $jira): string => $jira->comment('FB-1', IssueBody::make()->paragraph('x'))],
    'link' => [fn (JiraTracker $jira) => $jira->linkRelated('FB-1', 'FB-3')],
    'attach' => [fn (JiraTracker $jira): string => $jira->attach('FB-1', new AttachmentUpload('a.png', 'image/png', fopen('php://memory', 'r'), 0))],
    'redact issue' => [fn (JiraTracker $jira) => $jira->redactIssue('FB-1', IssueBody::make()->paragraph('erased'))],
    'redact comment' => [fn (JiraTracker $jira) => $jira->redactComment('FB-1', '20001', IssueBody::make()->paragraph('erased'))],
])->with(['moved out' => ['issue-moved'], 'missing' => ['missing']]);

it('refuses a malformed key or comment id without a request', function (): void {
    fakeJira([]);

    expect(fn (): string => jira()->comment('../x', IssueBody::make()))->toThrow(TrackerTargetViolationException::class)
        ->and(fn () => jira()->redactComment('FB-1', '1/../2', IssueBody::make()))->toThrow(TrackerTargetViolationException::class);

    Http::assertNothingSent();
});

it('checks both issues before linking them as related', function (): void {
    fakeJira([
        'issueLink' => Http::response(null, 201),
        'issue/FB-1*' => Http::response(jiraFixture('issue')),
        'issue/FB-3*' => Http::response(jiraFixture('issue', ['id' => '10003', 'key' => 'FB-3'])),
    ]);

    jira()->linkRelated('FB-1', 'FB-3');

    Http::assertSent(fn (Request $request): bool => $request->url() === JIRA_API.'issueLink'
        && $request['type'] === ['name' => 'Relates']
        && $request['inwardIssue'] === ['key' => 'FB-1']
        && $request['outwardIssue'] === ['key' => 'FB-3']);
});

it('refuses a link whose related issue is outside the project', function (): void {
    fakeJira([
        'issue/FB-1*' => Http::response(jiraFixture('issue')),
        'issue/OTHER-9*' => Http::response(jiraFixture('issue-moved')),
    ]);

    expect(fn () => jira()->linkRelated('FB-1', 'OTHER-9'))->toThrow(TrackerTargetViolationException::class, 'OTHER-9');

    Http::assertNotSent(fn (Request $request): bool => $request->url() === JIRA_API.'issueLink');
});

it('uploads an attachment with the no-check header', function (): void {
    fakeJira([
        'issue/FB-1/attachments' => Http::response(jiraFixture('attachments')),
        'issue/FB-1*' => Http::response(jiraFixture('issue')),
    ]);

    $stream = fopen('php://memory', 'r+');
    fwrite($stream, 'PNG!');

    expect(jira()->attach('FB-1', new AttachmentUpload('screenshot.png', 'image/png', $stream, 4)))->toBe('30001');

    Http::assertSent(fn (Request $request): bool => $request->url() === JIRA_API.'issue/FB-1/attachments'
        && $request->hasHeader('X-Atlassian-Token', 'no-check')
        && $request->isMultipart()
        && str_contains($request->body(), 'PNG!'));
});

it('replaces the description and a comment for erasure', function (): void {
    fakeJira([
        'issue/FB-1/comment/20001' => Http::response(null, 200),
        'issue/FB-1?*' => Http::response(jiraFixture('issue')),
        'issue/FB-1' => Http::response(null, 204),
    ]);

    jira()->redactComment('FB-1', '20001', IssueBody::make()->paragraph('Removed at the reporter\'s request.'));
    jira()->redactIssue('FB-1', IssueBody::make()->paragraph('Removed at the reporter\'s request.'));

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
        && $request->url() === JIRA_API.'issue/FB-1/comment/20001'
        && $request['body']['content'][0]['content'][0]['text'] === 'Removed at the reporter\'s request.');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
        && $request->url() === JIRA_API.'issue/FB-1'
        && $request['fields']['description']['type'] === 'doc');
});

it('turns a 429 into a rate-limit exception with Retry-After', function (array $headers, int $seconds): void {
    fakeJira(['search/jql' => Http::response(jiraFixture('rate-limited'), 429, $headers)]);

    try {
        jira()->searchOpen('export', 5);
        $this->fail('No exception was thrown.');
    } catch (TrackerRateLimitedException $exception) {
        expect($exception->retryAfterSeconds)->toBe($seconds)
            ->and($exception)->toBeInstanceOf(HecklerException::class);
    }
})->with([
    'seconds' => [['Retry-After' => '17'], 17],
    'none' => [[], 60],
]);

it('wraps other vendor errors without their body', function (): void {
    fakeJira(['issue' => Http::response(['errors' => ['summary' => 'secret customer words']], 400)]);

    expect(fn (): IssueSnapshot => jira()->create(newIssue()))->toThrow(function (TrackerRequestFailedException $exception): void {
        expect($exception->getMessage())->toBe('The [jira] issue tracker failed to create an issue: HTTP 400.')
            ->and($exception->httpStatus)->toBe(400);
    });
});

it('wraps a connection failure', function (): void {
    Http::fake([JIRA_TOKEN_URL => Http::response(jiraFixture('token')), JIRA_API.'*' => Http::failedConnection()]);

    expect(fn (): ?IssueSnapshot => jira()->find('FB-1'))->toThrow(TrackerRequestFailedException::class, 'could not be reached');
});

it('fails fast on missing config, naming the env var', function (array $config, string $env): void {
    config($config);
    fakeJira([]);

    expect(fn (): ?IssueSnapshot => jira()->find('FB-1'))->toThrow(TrackerNotConfiguredException::class, $env);

    Http::assertNothingSent();
})->with([
    'project key' => [['heckler.tracker.jira.project_key' => null], 'HECKLER_JIRA_PROJECT_KEY'],
    'cloud id' => [['heckler.tracker.jira.cloud_id' => ''], 'HECKLER_JIRA_CLOUD_ID'],
    'gateway url' => [['heckler.tracker.jira.gateway_url' => null], 'HECKLER_JIRA_GATEWAY_URL'],
    'client id' => [['heckler.tracker.jira.auth.oauth.client_id' => null], 'HECKLER_JIRA_CLIENT_ID'],
    'client secret' => [['heckler.tracker.jira.auth.oauth.client_secret' => null], 'HECKLER_JIRA_CLIENT_SECRET'],
    'token url' => [['heckler.tracker.jira.auth.oauth.token_url' => null], 'HECKLER_JIRA_TOKEN_URL'],
    'basic email' => [['heckler.tracker.jira.auth.driver' => 'basic', 'heckler.tracker.jira.auth.basic.token' => 't'], 'HECKLER_JIRA_EMAIL'],
    'basic token' => [['heckler.tracker.jira.auth.driver' => 'basic', 'heckler.tracker.jira.auth.basic.email' => 'e@x.test'], 'HECKLER_JIRA_API_TOKEN'],
    'basic site' => [['heckler.tracker.jira.auth.driver' => 'basic', 'heckler.tracker.jira.cloud_id' => null, 'heckler.tracker.jira.site_url' => null, 'heckler.tracker.jira.auth.basic.email' => 'e@x.test', 'heckler.tracker.jira.auth.basic.token' => 't'], 'HECKLER_JIRA_SITE_URL'],
    'auth driver' => [['heckler.tracker.jira.auth.driver' => 'jwt'], 'HECKLER_JIRA_AUTH'],
]);

it('reads config on every call', function (): void {
    fakeJira([]);
    Http::fake(['https://api.atlassian.com/ex/jira/cloud-2/rest/api/3/issue/OPS-1*' => Http::response(jiraFixture('issue', ['key' => 'OPS-1', 'fields' => ['project' => ['key' => 'OPS']]]))]);

    $tracker = app(Tracker::class);
    config(['heckler.tracker.jira.cloud_id' => 'cloud-2', 'heckler.tracker.jira.project_key' => 'OPS']);

    expect($tracker->find('OPS-1')?->key)->toBe('OPS-1')
        ->and($tracker->target()->key)->toBe('OPS');
});

it('gives the webhook secrets and parses payloads', function (): void {
    config([
        'heckler.tracker.jira.webhook.secret' => 'current',
        'heckler.tracker.jira.webhook.previous_secrets' => ['old', '', null],
    ]);

    expect(jira()->webhookSecret())->toBe('current')
        ->and(jira()->previousWebhookSecrets())->toBe(['old'])
        ->and(jira()->webhookHeaders())->toBe(['X-Atlassian-Webhook-Identifier'])
        ->and(jira()->parseWebhook(jiraFixture('webhook-issue-updated'))?->issueKey)->toBe('FB-1');
});
