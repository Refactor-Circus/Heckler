<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Testing;

use Carbon\CarbonImmutable;
use Closure;
use PHPUnit\Framework\Assert;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\LinksIssues;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\MapsPriority;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\ReceivesWebhooks;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\RedactsContent;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\UploadsAttachments;
use RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira\JiraSignatureValidator;
use RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira\JiraTracker;
use RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira\JiraWebhookParser;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueResolution;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerRateLimitedException;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerTargetViolationException;
use RefactorCircus\Heckler\Domains\Tracker\Values\AttachmentUpload;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueSnapshot;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueSummary;
use RefactorCircus\Heckler\Domains\Tracker\Values\NewIssue;
use RefactorCircus\Heckler\Domains\Tracker\Values\TrackerTarget;
use RefactorCircus\Heckler\Domains\Tracker\Values\WebhookEvent;
use Throwable;

/**
 * An in-memory tracker that records every call, for tests. Swap it in with
 * Heckler::fakeTracker():
 *
 *     $tracker = Heckler::fakeTracker([TrackerCapability::LinksIssues]);
 *     $tracker->seed('FAKE-7', summary: 'Export is broken');
 *
 *     // ... run the code under test ...
 *
 *     $tracker->assertCreated(fn (NewIssue $issue): bool => $issue->trackerType === 'Bug');
 *     $tracker->assertLinked('FAKE-8', 'FAKE-7');
 *     $tracker->transition('FAKE-8', IssueStateCategory::Done);
 *
 * Only seeded and created issues are in the target: find() returns null for
 * any other key, and a write to one throws TrackerTargetViolationException,
 * as a real driver's write guard does. It implements every capability
 * interface, but supports() answers true only for the capabilities it was
 * given. Webhooks use Jira's signature and payload shape.
 */
final class FakeTracker implements LinksIssues, MapsPriority, ReceivesWebhooks, RedactsContent, Tracker, UploadsAttachments
{
    /**
     * @var array<string, IssueSnapshot>
     */
    private array $issues = [];

    /**
     * @var array<string, string>
     */
    private array $summaries = [];

    /**
     * @var array<string, string> idempotency key => issue key
     */
    private array $idempotency = [];

    /**
     * @var list<NewIssue>
     */
    private array $created = [];

    /**
     * @var list<array{key: string, body: IssueBody, id: string}>
     */
    private array $comments = [];

    /**
     * @var list<array{key: string, related: string}>
     */
    private array $links = [];

    /**
     * @var list<array{key: string, file: AttachmentUpload, id: string}>
     */
    private array $attachments = [];

    /**
     * @var list<array{key: string, commentId: ?string, notice: IssueBody}>
     */
    private array $redactions = [];

    /**
     * @var list<array{terms: string, limit: int}>
     */
    private array $searches = [];

    /**
     * @var list<string>
     */
    private array $finds = [];

    private ?Throwable $nextFailure = null;

    private int $sequence = 0;

    private ?string $webhookSecret = null;

    /**
     * @var list<string>
     */
    private array $previousWebhookSecrets = [];

    /**
     * @param  list<TrackerCapability>  $capabilities
     */
    public function __construct(
        private readonly array $capabilities = [],
        private readonly string $name = 'fake',
        private readonly string $project = 'FAKE',
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function target(): TrackerTarget
    {
        return new TrackerTarget($this->name, $this->project, $this->name);
    }

    public function supports(TrackerCapability $capability): bool
    {
        return in_array($capability, $this->capabilities, true);
    }

    /**
     * Put an issue in the target.
     */
    public function seed(
        string $key,
        IssueStateCategory $state = IssueStateCategory::Unstarted,
        ?IssueResolution $resolution = null,
        string $summary = '',
        ?string $idempotencyKey = null,
    ): IssueSnapshot {
        $this->summaries[$key] = $summary;

        if ($idempotencyKey !== null) {
            $this->idempotency[$idempotencyKey] = $key;
        }

        return $this->issues[$key] = $this->snapshot($key, (string) (10000 + ++$this->sequence), $state, $resolution);
    }

    /**
     * Move an issue to another state, as someone working it in the tracker
     * would.
     */
    public function transition(string $key, IssueStateCategory $state, ?IssueResolution $resolution = null): IssueSnapshot
    {
        Assert::assertArrayHasKey($key, $this->issues, "Issue [{$key}] is not in the fake tracker; seed() it first.");

        return $this->issues[$key] = $this->snapshot($key, $this->issues[$key]->id, $state, $state->isClosed() ? ($resolution ?? IssueResolution::Completed) : null);
    }

    /**
     * Take an issue out of the target, as deleting or moving it does: find()
     * returns null for it from now on.
     */
    public function lose(string $key): static
    {
        unset($this->issues[$key]);

        return $this;
    }

    /**
     * Make the next call, of any method, throw this.
     */
    public function failNext(Throwable $exception): static
    {
        $this->nextFailure = $exception;

        return $this;
    }

    /**
     * Make the next call, of any method, throw TrackerRateLimitedException.
     */
    public function rateLimitNext(int $retryAfterSeconds = 60): static
    {
        return $this->failNext(new TrackerRateLimitedException($retryAfterSeconds));
    }

    /**
     * Sign webhooks with this secret (and accept the previous ones).
     *
     * @param  list<string>  $previous
     */
    public function withWebhookSecret(?string $secret, array $previous = []): static
    {
        $this->webhookSecret = $secret;
        $this->previousWebhookSecrets = $previous;

        return $this;
    }

    public function searchOpen(string $terms, int $limit): array
    {
        $this->throwIfFailing();

        $this->searches[] = ['terms' => $terms, 'limit' => $limit];

        if (trim($terms) === '' || $limit < 1) {
            return [];
        }

        $open = array_filter($this->issues, fn (IssueSnapshot $issue): bool => $issue->isOpen());

        return array_slice(array_values(array_map(
            fn (IssueSnapshot $issue): IssueSummary => new IssueSummary($issue->key, $this->summaries[$issue->key] ?? '', $issue->state, $issue->updated),
            $open,
        )), 0, $limit);
    }

    public function find(string $key): ?IssueSnapshot
    {
        $this->throwIfFailing();

        $this->finds[] = $key;

        return $this->issues[$key] ?? null;
    }

    public function findByIdempotencyKey(string $key): ?IssueSnapshot
    {
        $this->throwIfFailing();

        $issueKey = $this->idempotency[$key] ?? null;

        return $issueKey === null ? null : ($this->issues[$issueKey] ?? null);
    }

    public function create(NewIssue $issue): IssueSnapshot
    {
        $this->throwIfFailing();

        $this->created[] = $issue;
        $key = $this->project.'-'.(count($this->created));

        while (isset($this->issues[$key])) {
            $key .= '0';
        }

        return $this->seed($key, summary: $issue->summary, idempotencyKey: $issue->idempotencyKey);
    }

    public function comment(string $key, IssueBody $body): string
    {
        $this->throwIfFailing();
        $this->guard($key);

        $id = (string) (20000 + count($this->comments) + 1);
        $this->comments[] = ['key' => $key, 'body' => $body, 'id' => $id];

        return $id;
    }

    public function linkRelated(string $key, string $relatedKey): void
    {
        $this->throwIfFailing();
        $this->guard($key);
        $this->guard($relatedKey);

        $this->links[] = ['key' => $key, 'related' => $relatedKey];
    }

    public function attach(string $key, AttachmentUpload $file): string
    {
        $this->throwIfFailing();
        $this->guard($key);

        $id = (string) (30000 + count($this->attachments) + 1);
        $this->attachments[] = ['key' => $key, 'file' => $file, 'id' => $id];

        return $id;
    }

    public function redactIssue(string $key, IssueBody $notice): void
    {
        $this->throwIfFailing();
        $this->guard($key);

        $this->redactions[] = ['key' => $key, 'commentId' => null, 'notice' => $notice];
    }

    public function redactComment(string $key, string $commentId, IssueBody $notice): void
    {
        $this->throwIfFailing();
        $this->guard($key);

        $this->redactions[] = ['key' => $key, 'commentId' => $commentId, 'notice' => $notice];
    }

    public function mapPriority(string $priority): ?string
    {
        return $priority === '' ? null : ucfirst($priority);
    }

    public function signatureValidator(): string
    {
        return JiraSignatureValidator::class;
    }

    public function deliveryHeader(): string
    {
        return JiraTracker::DELIVERY_HEADER;
    }

    public function webhookHeaders(): array
    {
        return [JiraTracker::DELIVERY_HEADER];
    }

    public function webhookSecret(): ?string
    {
        return $this->webhookSecret;
    }

    public function previousWebhookSecrets(): array
    {
        return $this->previousWebhookSecrets;
    }

    public function parseWebhook(array $payload): ?WebhookEvent
    {
        return JiraWebhookParser::parse($payload);
    }

    /**
     * @return list<NewIssue>
     */
    public function created(): array
    {
        return $this->created;
    }

    /**
     * @return list<array{key: string, body: IssueBody, id: string}>
     */
    public function comments(): array
    {
        return $this->comments;
    }

    /**
     * @return list<array{key: string, related: string}>
     */
    public function links(): array
    {
        return $this->links;
    }

    /**
     * @return list<array{key: string, file: AttachmentUpload, id: string}>
     */
    public function attachments(): array
    {
        return $this->attachments;
    }

    /**
     * @return list<array{key: string, commentId: ?string, notice: IssueBody}>
     */
    public function redactions(): array
    {
        return $this->redactions;
    }

    /**
     * @return list<array{terms: string, limit: int}>
     */
    public function searches(): array
    {
        return $this->searches;
    }

    /**
     * The keys find() was asked for, in order (a call that threw included
     * only when it got past the scripted failure).
     *
     * @return list<string>
     */
    public function finds(): array
    {
        return $this->finds;
    }

    /**
     * An issue was created, one the callback accepts when one is given.
     *
     * @param  (Closure(NewIssue): bool)|null  $callback
     */
    public function assertCreated(?Closure $callback = null): void
    {
        Assert::assertNotEmpty(
            array_filter($this->created, fn (NewIssue $issue): bool => $callback === null || $callback($issue)),
            'No matching issue was created.',
        );
    }

    /**
     * A comment was posted, on that issue and accepted by the callback when
     * they are given.
     *
     * @param  (Closure(IssueBody): bool)|null  $callback
     */
    public function assertCommented(?string $key = null, ?Closure $callback = null): void
    {
        Assert::assertNotEmpty(
            array_filter($this->comments, fn (array $comment): bool => ($key === null || $comment['key'] === $key) && ($callback === null || $callback($comment['body']))),
            $key === null ? 'No matching comment was posted.' : "No matching comment was posted on [{$key}].",
        );
    }

    /**
     * Two issues were linked as related, these when given.
     */
    public function assertLinked(?string $key = null, ?string $relatedKey = null): void
    {
        Assert::assertNotEmpty(
            array_filter($this->links, fn (array $link): bool => ($key === null || $link['key'] === $key) && ($relatedKey === null || $link['related'] === $relatedKey)),
            'No matching link was made.',
        );
    }

    /**
     * Nothing was created, commented, linked, attached or redacted.
     */
    public function assertNothingWritten(): void
    {
        Assert::assertSame(
            ['created' => 0, 'comments' => 0, 'links' => 0, 'attachments' => 0, 'redactions' => 0],
            [
                'created' => count($this->created),
                'comments' => count($this->comments),
                'links' => count($this->links),
                'attachments' => count($this->attachments),
                'redactions' => count($this->redactions),
            ],
            'The tracker was written to.',
        );
    }

    /**
     * @throws TrackerTargetViolationException
     */
    private function guard(string $key): void
    {
        if (! isset($this->issues[$key])) {
            throw TrackerTargetViolationException::forKey($key, $this->target());
        }
    }

    private function throwIfFailing(): void
    {
        if ($this->nextFailure !== null) {
            $failure = $this->nextFailure;
            $this->nextFailure = null;

            throw $failure;
        }
    }

    private function snapshot(string $key, string $id, IssueStateCategory $state, ?IssueResolution $resolution): IssueSnapshot
    {
        return new IssueSnapshot($id, $key, 'https://tracker.test/browse/'.$key, $state, $resolution, ucfirst($state->value), CarbonImmutable::now());
    }
}
