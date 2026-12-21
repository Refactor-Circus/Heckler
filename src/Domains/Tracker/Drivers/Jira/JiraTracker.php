<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira;

use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\LinksIssues;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\MapsPriority;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\ReceivesWebhooks;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\RedactsContent;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\UploadsAttachments;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueResolution;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerNotConfiguredException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRequestFailedException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerTargetViolationException;
use RefactorCircus\Heckler\Domains\Tracker\Rendering\AdfRenderer;
use RefactorCircus\Heckler\Domains\Tracker\Values\AttachmentUpload;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueSnapshot;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueSummary;
use RefactorCircus\Heckler\Domains\Tracker\Values\NewIssue;
use RefactorCircus\Heckler\Domains\Tracker\Values\TrackerTarget;
use RefactorCircus\Heckler\Domains\Tracker\Values\WebhookEvent;
use Throwable;

/**
 * Jira Cloud, over REST v3, pinned to `heckler.tracker.jira.project_key`.
 *
 * Requests go to `{gateway_url}/{cloud_id}/rest/api/3/`. With `basic` auth
 * and no `cloud_id` they go to `{site_url}/rest/api/3/`, where a classic
 * (unscoped) API token works; scoped tokens and OAuth work only through the
 * gateway. JSON, no redirects followed, the configured timeouts, and no
 * HTTP-level retry: a create that timed out is found again by its
 * idempotency label, never sent twice.
 *
 * Config is read on every call and nothing is kept between calls but the
 * OAuth token, in the cache (Octane-safe). Every write by key re-reads the
 * issue first and refuses it unless the issue is in the project now: Jira
 * answers an old key with the moved issue, so a key's prefix proves nothing.
 */
final class JiraTracker implements LinksIssues, MapsPriority, ReceivesWebhooks, RedactsContent, Tracker, UploadsAttachments
{
    public const string NAME = 'jira';

    /**
     * A Jira issue key. Anything else is never requested.
     */
    public const string KEY_PATTERN = '/^[A-Z][A-Z0-9_]+-\d+$/';

    public const string DELIVERY_HEADER = 'X-Atlassian-Webhook-Identifier';

    private const string CONFIG = 'heckler.tracker.jira.';

    /**
     * The fields find() and the idempotency lookup read.
     */
    private const string SNAPSHOT_FIELDS = 'project,status,resolution,updated';

    private const int DEFAULT_RETRY_AFTER = 60;

    /**
     * @var list<TrackerCapability>
     */
    private const array CAPABILITIES = [
        TrackerCapability::LinksIssues,
        TrackerCapability::UploadsAttachments,
        TrackerCapability::ReceivesWebhooks,
        TrackerCapability::MapsPriority,
        TrackerCapability::RedactsContent,
    ];

    public function __construct(private readonly Repository $config) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function target(): TrackerTarget
    {
        return new TrackerTarget(self::NAME, $this->projectKey(), $this->optional('cloud_id') ?? $this->optional('site_url') ?? '');
    }

    public function supports(TrackerCapability $capability): bool
    {
        return in_array($capability, self::CAPABILITIES, true);
    }

    public function searchOpen(string $terms, int $limit): array
    {
        $project = $this->projectKey();
        $terms = Str::squish((string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $terms));
        $terms = trim(mb_substr($terms, 0, 200));

        if ($terms === '' || $limit < 1) {
            return [];
        }

        $response = $this->send('search issues', fn (PendingRequest $request): Response => $request->post('search/jql', [
            'jql' => 'project = '.self::quote($project).' AND statusCategory != Done AND text ~ '.self::quote($terms).' ORDER BY created DESC',
            'fields' => ['summary', 'status', 'created'],
            'maxResults' => min($limit, 100),
        ]));

        $this->ensureSuccessful($response, 'search issues');

        $summaries = [];

        foreach (self::issues($response) as $issue) {
            $key = $issue['key'] ?? null;
            $fields = is_array($issue['fields'] ?? null) ? $issue['fields'] : [];
            $summary = $fields['summary'] ?? null;

            if (! is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1) {
                continue;
            }

            [$state] = $this->state($fields);

            $summaries[] = new IssueSummary($key, is_string($summary) ? $summary : '', $state, self::date($fields['created'] ?? null));
        }

        return array_slice($summaries, 0, $limit);
    }

    public function find(string $key): ?IssueSnapshot
    {
        $project = $this->projectKey();

        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            return null;
        }

        $response = $this->send('read an issue', fn (PendingRequest $request): Response => $request->get('issue/'.$key, [
            'fields' => self::SNAPSHOT_FIELDS,
        ]));

        if ($response->status() === 404) {
            return null;
        }

        $this->ensureSuccessful($response, 'read an issue');

        $issue = $response->json();

        return is_array($issue) ? $this->snapshot($issue, $project) : throw TrackerRequestFailedException::unexpected(self::NAME, 'read an issue');
    }

    public function findByIdempotencyKey(string $key): ?IssueSnapshot
    {
        $project = $this->projectKey();

        if (trim($key) === '') {
            return null;
        }

        $response = $this->send('look up an issue by its idempotency label', fn (PendingRequest $request): Response => $request->post('search/jql', [
            'jql' => 'project = '.self::quote($project).' AND labels = '.self::quote($this->idempotencyLabel($key)).' ORDER BY created ASC',
            'fields' => explode(',', self::SNAPSHOT_FIELDS),
            'maxResults' => 1,
        ]));

        $this->ensureSuccessful($response, 'look up an issue by its idempotency label');

        foreach (self::issues($response) as $issue) {
            return $this->snapshot($issue, $project);
        }

        return null;
    }

    public function create(NewIssue $issue): IssueSnapshot
    {
        $project = $this->projectKey();
        $summary = trim(mb_substr(Str::squish($issue->summary), 0, 250));

        $fields = [
            'project' => ['key' => $project],
            'issuetype' => ['name' => $issue->trackerType ?? $this->optional('issue_type') ?? 'Task'],
            'summary' => $summary === '' ? 'Feedback' : $summary,
            'description' => AdfRenderer::render($issue->body),
            'labels' => $this->labels($issue),
        ];

        $priority = $issue->priority === null ? null : $this->mapPriority($issue->priority);

        if ($priority !== null) {
            $fields['priority'] = ['name' => $priority];
        }

        $assignee = $this->optional('default_assignee_account_id');

        if ($assignee !== null) {
            $fields['assignee'] = ['accountId' => $assignee];
        }

        $response = $this->send('create an issue', fn (PendingRequest $request): Response => $request->post('issue', ['fields' => $fields]));

        $this->ensureSuccessful($response, 'create an issue');

        $id = $response->json('id');
        $key = $response->json('key');

        if (! (is_string($id) || is_int($id)) || ! is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw TrackerRequestFailedException::unexpected(self::NAME, 'create an issue');
        }

        return new IssueSnapshot((string) $id, $key, $this->url($key), IssueStateCategory::Unstarted, null, null, CarbonImmutable::now());
    }

    public function comment(string $key, IssueBody $body): string
    {
        $issue = $this->guard($key);

        $response = $this->send('comment on an issue', fn (PendingRequest $request): Response => $request->post('issue/'.$issue->key.'/comment', [
            'body' => AdfRenderer::render($body),
        ]));

        $this->ensureSuccessful($response, 'comment on an issue');

        $id = $response->json('id');

        return is_string($id) || is_int($id) ? (string) $id : throw TrackerRequestFailedException::unexpected(self::NAME, 'comment on an issue');
    }

    public function linkRelated(string $key, string $relatedKey): void
    {
        $issue = $this->guard($key);
        $related = $this->guard($relatedKey);

        $response = $this->send('link issues', fn (PendingRequest $request): Response => $request->post('issueLink', [
            'type' => ['name' => $this->optional('relates_link_type') ?? 'Relates'],
            'inwardIssue' => ['key' => $issue->key],
            'outwardIssue' => ['key' => $related->key],
        ]));

        $this->ensureSuccessful($response, 'link issues');
    }

    public function attach(string $key, AttachmentUpload $file): string
    {
        $issue = $this->guard($key);

        $response = $this->send('attach a file', function (PendingRequest $request) use ($issue, $file): Response {
            $meta = is_resource($file->stream) ? stream_get_meta_data($file->stream) : null;

            if ($meta !== null && $meta['seekable']) {
                rewind($file->stream);
            }

            return $request
                ->withHeaders(['X-Atlassian-Token' => 'no-check'])
                ->attach('file', $file->stream, $file->name, ['Content-Type' => $file->mime])
                ->post('issue/'.$issue->key.'/attachments');
        });

        $this->ensureSuccessful($response, 'attach a file');

        $id = $response->json('0.id');

        return is_string($id) || is_int($id) ? (string) $id : throw TrackerRequestFailedException::unexpected(self::NAME, 'attach a file');
    }

    public function redactIssue(string $key, IssueBody $notice): void
    {
        $issue = $this->guard($key);

        $response = $this->send('redact an issue', fn (PendingRequest $request): Response => $request->put('issue/'.$issue->key, [
            'fields' => ['description' => AdfRenderer::render($notice)],
        ]));

        $this->ensureSuccessful($response, 'redact an issue');
    }

    public function redactComment(string $key, string $commentId, IssueBody $notice): void
    {
        if (preg_match('/^\d+$/', $commentId) !== 1) {
            throw TrackerTargetViolationException::forComment($key, $commentId);
        }

        $issue = $this->guard($key);

        $response = $this->send('redact a comment', fn (PendingRequest $request): Response => $request->put('issue/'.$issue->key.'/comment/'.$commentId, [
            'body' => AdfRenderer::render($notice),
        ]));

        $this->ensureSuccessful($response, 'redact a comment');
    }

    public function mapPriority(string $priority): ?string
    {
        $map = $this->config->get(self::CONFIG.'priority_map', []);
        $mapped = is_array($map) ? ($map[$priority] ?? null) : null;

        return is_string($mapped) && $mapped !== '' ? $mapped : null;
    }

    public function signatureValidator(): string
    {
        return JiraSignatureValidator::class;
    }

    public function deliveryHeader(): string
    {
        return self::DELIVERY_HEADER;
    }

    public function webhookHeaders(): array
    {
        return [self::DELIVERY_HEADER];
    }

    public function webhookSecret(): ?string
    {
        return $this->optional('webhook.secret');
    }

    public function previousWebhookSecrets(): array
    {
        $secrets = $this->config->get(self::CONFIG.'webhook.previous_secrets', []);

        return array_values(array_filter(is_array($secrets) ? $secrets : [], fn (mixed $secret): bool => is_string($secret) && $secret !== ''));
    }

    public function parseWebhook(array $payload): ?WebhookEvent
    {
        return JiraWebhookParser::parse($payload);
    }

    /**
     * The issue, read now, when it is in the project; else the write is
     * refused.
     *
     * @throws TrackerTargetViolationException
     */
    private function guard(string $key): IssueSnapshot
    {
        return $this->find($key) ?? throw TrackerTargetViolationException::forKey($key, $this->target());
    }

    /**
     * Send a request, once more with a fresh token after a 401 under OAuth,
     * turning a 429 into TrackerRateLimitedException and an unreachable
     * Jira into TrackerRequestFailedException.
     *
     * @param  Closure(PendingRequest): Response  $call
     */
    private function send(string $operation, Closure $call): Response
    {
        $response = $this->attempt($operation, $call);

        if ($response->status() === 401 && $this->authDriver() === 'oauth') {
            Cache::forget($this->tokenCacheKey());

            $response = $this->attempt($operation, $call);
        }

        if ($response->status() === 429) {
            throw new TrackerRateLimitedException(self::retryAfter($response));
        }

        return $response;
    }

    /**
     * @param  Closure(PendingRequest): Response  $call
     */
    private function attempt(string $operation, Closure $call): Response
    {
        $request = $this->request();

        try {
            return $call($request);
        } catch (ConnectionException $exception) {
            throw TrackerRequestFailedException::unreachable(self::NAME, $operation, $exception);
        }
    }

    /**
     * A request to the REST API, authenticated.
     */
    private function request(): PendingRequest
    {
        $request = $this->http()->baseUrl($this->baseUrl());

        if ($this->authDriver() === 'basic') {
            return $request->withBasicAuth(
                $this->required('auth.basic.email', 'HECKLER_JIRA_EMAIL'),
                $this->required('auth.basic.token', 'HECKLER_JIRA_API_TOKEN'),
            );
        }

        return $request->withToken($this->token());
    }

    /**
     * JSON, no redirects, the configured timeouts, no retry.
     */
    private function http(): PendingRequest
    {
        $timeout = $this->config->get(self::CONFIG.'timeout.request', 20);
        $connect = $this->config->get(self::CONFIG.'timeout.connect', 10);

        return Http::acceptJson()
            ->withoutRedirecting()
            ->timeout(is_numeric($timeout) ? max(1, (int) $timeout) : 20)
            ->connectTimeout(is_numeric($connect) ? max(1, (int) $connect) : 10);
    }

    private function baseUrl(): string
    {
        $cloudId = $this->optional('cloud_id');

        if ($this->authDriver() === 'basic' && $cloudId === null) {
            $site = $this->optional('site_url') ?? throw TrackerNotConfiguredException::missing(self::NAME, self::CONFIG.'cloud_id', 'HECKLER_JIRA_CLOUD_ID (or HECKLER_JIRA_SITE_URL for a classic API token)');

            return rtrim($site, '/').'/rest/api/3/';
        }

        $gateway = $this->required('gateway_url', 'HECKLER_JIRA_GATEWAY_URL');

        return rtrim($gateway, '/').'/'.rawurlencode($this->required('cloud_id', 'HECKLER_JIRA_CLOUD_ID')).'/rest/api/3/';
    }

    /**
     * The OAuth client-credentials token, cached with `Cache::flexible` so
     * it is refreshed in the background before it expires.
     */
    private function token(): string
    {
        $clientId = $this->required('auth.oauth.client_id', 'HECKLER_JIRA_CLIENT_ID');
        $clientSecret = $this->required('auth.oauth.client_secret', 'HECKLER_JIRA_CLIENT_SECRET');
        $tokenUrl = $this->required('auth.oauth.token_url', 'HECKLER_JIRA_TOKEN_URL');
        $audience = $this->optional('auth.oauth.audience');

        return Cache::flexible($this->tokenCacheKey(), $this->tokenTtl(), fn (): string => $this->fetchToken($tokenUrl, $clientId, $clientSecret, $audience));
    }

    private function fetchToken(string $tokenUrl, string $clientId, string $clientSecret, ?string $audience): string
    {
        $payload = ['grant_type' => 'client_credentials', 'client_id' => $clientId, 'client_secret' => $clientSecret];

        if ($audience !== null) {
            $payload['audience'] = $audience;
        }

        try {
            $response = $this->http()->post($tokenUrl, $payload);
        } catch (ConnectionException $exception) {
            throw TrackerRequestFailedException::unreachable(self::NAME, 'fetch an access token', $exception);
        }

        if ($response->status() === 429) {
            throw new TrackerRateLimitedException(self::retryAfter($response));
        }

        $this->ensureSuccessful($response, 'fetch an access token');

        $token = $response->json('access_token');

        return is_string($token) && $token !== '' ? $token : throw TrackerRequestFailedException::unexpected(self::NAME, 'fetch an access token');
    }

    private function tokenCacheKey(): string
    {
        return $this->optional('auth.oauth.cache_key') ?? '{heckler:jira-token}';
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function tokenTtl(): array
    {
        $ttl = $this->config->get(self::CONFIG.'auth.oauth.ttl');

        if (is_array($ttl) && is_numeric($ttl[0] ?? null) && is_numeric($ttl[1] ?? null)) {
            return [(int) $ttl[0], (int) $ttl[1]];
        }

        return [2700, 3000];
    }

    private function authDriver(): string
    {
        $driver = $this->config->get(self::CONFIG.'auth.driver', 'oauth');

        if (! in_array($driver, ['oauth', 'basic'], true)) {
            throw TrackerNotConfiguredException::invalid(self::NAME, self::CONFIG.'auth.driver', 'HECKLER_JIRA_AUTH', $driver, ['oauth', 'basic']);
        }

        return $driver;
    }

    private function projectKey(): string
    {
        return $this->required('project_key', 'HECKLER_JIRA_PROJECT_KEY');
    }

    /**
     * The configured labels, the caller's and the idempotency label, each
     * without whitespace (Jira refuses it).
     *
     * @return list<string>
     */
    private function labels(NewIssue $issue): array
    {
        $configured = $this->config->get(self::CONFIG.'labels', []);
        $labels = [...(is_array($configured) ? $configured : []), ...$issue->labels, $this->idempotencyLabel($issue->idempotencyKey)];

        return array_values(array_unique(array_filter(
            array_map(fn (mixed $label): string => is_string($label) ? (string) preg_replace('/\s+/u', '-', trim($label)) : '', $labels),
            fn (string $label): bool => $label !== '',
        )));
    }

    private function idempotencyLabel(string $key): string
    {
        return ($this->optional('reference_label_prefix') ?? 'feedback-key-').preg_replace('/\s+/u', '-', trim($key));
    }

    private function url(string $key): ?string
    {
        $site = $this->optional('site_url');

        return $site === null ? null : rtrim($site, '/').'/browse/'.$key;
    }

    /**
     * The issue as a snapshot, or null when it is not in the project.
     *
     * @param  array<array-key, mixed>  $issue
     */
    private function snapshot(array $issue, string $project): ?IssueSnapshot
    {
        $fields = is_array($issue['fields'] ?? null) ? $issue['fields'] : [];
        $id = $issue['id'] ?? null;
        $key = $issue['key'] ?? null;
        $actualProject = is_array($fields['project'] ?? null) ? ($fields['project']['key'] ?? null) : null;

        if (! (is_string($id) || is_int($id)) || ! is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw TrackerRequestFailedException::unexpected(self::NAME, 'read an issue');
        }

        if ($actualProject !== $project) {
            return null;
        }

        [$state, $resolution] = $this->state($fields);
        $status = is_array($fields['status'] ?? null) ? ($fields['status']['name'] ?? null) : null;

        return new IssueSnapshot((string) $id, $key, $this->url($key), $state, $resolution, is_string($status) ? $status : null, self::date($fields['updated'] ?? null));
    }

    /**
     * Jira's status category and resolution in Heckler's terms: `new` is
     * unstarted, `indeterminate` started, `done` done, or cancelled when the
     * resolution is one of `cancelled_resolutions`.
     *
     * @param  array<array-key, mixed>  $fields
     * @return array{0: IssueStateCategory, 1: ?IssueResolution}
     */
    private function state(array $fields): array
    {
        $status = is_array($fields['status'] ?? null) ? $fields['status'] : [];
        $category = is_array($status['statusCategory'] ?? null) ? ($status['statusCategory']['key'] ?? null) : null;
        $resolution = is_array($fields['resolution'] ?? null) ? ($fields['resolution']['name'] ?? null) : null;
        $resolution = is_string($resolution) ? mb_strtolower(trim($resolution)) : null;

        $state = match ($category) {
            'new' => IssueStateCategory::Unstarted,
            'indeterminate' => IssueStateCategory::Started,
            'done' => $resolution !== null && in_array($resolution, $this->cancelledResolutions(), true) ? IssueStateCategory::Cancelled : IssueStateCategory::Done,
            'undefined' => IssueStateCategory::Triage,
            default => IssueStateCategory::Unstarted,
        };

        return [$state, match (true) {
            ! $state->isClosed() => null,
            $resolution === 'duplicate' => IssueResolution::Duplicate,
            $state === IssueStateCategory::Cancelled => IssueResolution::NotPlanned,
            default => IssueResolution::Completed,
        }];
    }

    /**
     * @return list<string>
     */
    private function cancelledResolutions(): array
    {
        $resolutions = $this->config->get(self::CONFIG.'cancelled_resolutions', []);

        return array_values(array_map(
            fn (string $resolution): string => mb_strtolower(trim($resolution)),
            array_filter(is_array($resolutions) ? $resolutions : [], is_string(...)),
        ));
    }

    private function ensureSuccessful(Response $response, string $operation): void
    {
        if (! $response->successful()) {
            throw TrackerRequestFailedException::forStatus(self::NAME, $operation, $response->status());
        }
    }

    private function required(string $path, string $env): string
    {
        return $this->optional($path) ?? throw TrackerNotConfiguredException::missing(self::NAME, self::CONFIG.$path, $env);
    }

    private function optional(string $path): ?string
    {
        $value = $this->config->get(self::CONFIG.$path);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function issues(Response $response): array
    {
        $issues = $response->json('issues');

        return is_array($issues) ? array_values(array_filter($issues, is_array(...))) : [];
    }

    /**
     * A JQL string literal.
     */
    private static function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    /**
     * Seconds to wait from `Retry-After` (seconds or an HTTP date); a
     * minute when Jira gives none.
     */
    private static function retryAfter(Response $response): int
    {
        $header = trim($response->header('Retry-After'));

        if (is_numeric($header)) {
            return max(1, (int) ceil((float) $header));
        }

        $date = $header === '' ? false : strtotime($header);

        return $date === false ? self::DEFAULT_RETRY_AFTER : max(1, $date - time());
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
