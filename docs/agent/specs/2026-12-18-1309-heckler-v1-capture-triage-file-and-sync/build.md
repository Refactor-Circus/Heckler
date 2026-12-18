# Build log

## Group 1: Package shell, config, support

Status: done. `composer test` green (PHPStan 0 errors, Pint passed, type coverage 100%, Pest 109 passed / 314 assertions).

### Files added or changed

- `config/heckler.php`: the full config of AC 80, a banner on every section (27).
- `src/HecklerServiceProvider.php` (Keystone `PackageServiceProvider`), `src/Heckler.php`, `src/Facades/Heckler.php`
- `src/Exceptions/{HecklerException, InvalidConfigurationException, PseudonymKeyMissingException}.php`
- `src/Mcp/HecklerServer.php` (empty `TOOLS`)
- `src/Support/Tables.php`, `src/Support/Organization.php`, `src/Support/Authorization/HecklerAbilities.php`
- `src/Support/Redaction/{Redactor, PatternRedactor, Redacted}.php`
- `src/Domains/DomainServiceProvider.php`, `src/Domains/{Report,Attachment,Triage,Tracker,Sync}/{X}ServiceProvider.php` (empty, extend Keystone `Support\ServiceProvider`)
- `database/migrations/.gitkeep` (so PHPStan's `database` path and the migration publish tag exist; delete it when the migration lands)
- `tests/TestCase.php`, `tests/Pest.php`, `tests/ArchTest.php`, `tests/Feature/{PackageTest, ComposerTest}.php`, `tests/Unit/PatternRedactorTest.php` (removed `tests/Unit/.gitkeep`)

### Public APIs for later groups

- `Heckler` (singleton; facade `RefactorCircus\Heckler\Facades\Heckler`). Hooks are closures set at boot, called per use:
  - `gateUsing(Closure(string $switch, ?Authenticatable): bool)`; `allows(string $switch, ?Authenticatable $user): bool`. Switch constants `Heckler::FEEDBACK|SUBMIT|FILING`, list `Heckler::SWITCHES`. `heckler.enabled` off makes every switch false; no gate passes all; an unknown switch throws `InvalidArgumentException`. Callers check `feedback` and the specific switch themselves (e.g. submit tool: `allows('feedback', $u) && allows('submit', $u)`).
  - `organizationUsing(Closure(Authenticatable): Model|array{type,id,name?}|null)`; `organizationFor(Authenticatable): ?Support\Organization` (readonly `type`, `id` (string), `?name`; a Model gives its morph class, key and `name` attribute).
  - `factsUsing(Closure(ReportModel): array<string, ?string>)`; `facts(Model $report): array<string, ?string>` (drops non-string labels/values).
  - `redactUsing(Closure(string $text, string $field): string)` (appends; rules run in order); `redactionRules(): list<Closure>`.
  - `scanAttachmentsUsing(?Closure)`; `attachmentScanner(): ?Closure` (Group 3 calls it with the AttachmentModel, expects a ScanResult).
  - `reportUrlUsing(?Closure(ReportModel): ?string)`; `reportUrl(Model $report): ?string`.
  - `notifyUsing(?Closure(ReportModel, PublicStatus, PublicStatus): bool)`; `notifier(): ?Closure`; `notifiedByHost(Model $report, UnitEnum $from, UnitEnum $to): bool`.
  - Not added (later groups): `extendTracker`, `fakeTracker` (Group 2), `fakeTriage` (Group 5).
- `Support\Redaction\Redactor::redact(string $text, string $field = 'message'): Redacted` (`Redacted { string $text; int $count }`). Bound (not singleton) to `PatternRedactor($heckler, enabled: heckler.redaction.enabled)`, so the switch is read per resolve. Kinds: `private_key`, `bearer`, `jwt`, `aws_key`, `secret` (keeps the label: `password=[redacted:secret]`), `email`, `iban` (mod-97 checked), `card` (Luhn), `ssn`, `phone`. Host rules run after; their `[redacted:` markers are added to the count. `new PatternRedactor()` works framework-free.
- `Support\Tables`: keys `reports`, `attachments`; `Tables::name()`, `connection()`, `db()`, `qualified()` (Keystone).
- `Support\Authorization\HecklerAbilities`: `SUBMIT`, `VIEW_ANY`, `MANAGE`, `VIEW_AUDIT`; `ABILITIES`, `MEMBER`, `KEYS` (config keys `submit`, `view_any`, `manage`, `view_audit`), `define()`, `grantTo()`, `name(string $key)`.
- Exceptions: `HecklerException` (abstract, Keystone `PackageException`), `InvalidConfigurationException::notOneOf($key, $value, $allowed)` (500), `PseudonymKeyMissingException` (500, names `HECKLER_PSEUDONYM_KEY`).
- `HecklerServiceProvider::FILING_MODES`, `REPORTER_MODES`; boot validates both config values.
- `HecklerServer::TOOLS` is `[]`; Group 8 fills it.
- Config keys: everything in AC 80. Notable shapes: `types.{key}` is `{label, file, tracker_type}` with `tracker_type` a single string (Jira issue type name) or null; `tracker.jira.priority_map` `low|normal|high|urgent => Low|Medium|High|Highest`; `tracker.jira.auth.oauth.audience` defaults `api.atlassian.com`; `policies` is `[]`.
- Tests (`tests/Pest.php`): `user()`, `admin()`, `member()` (FakePermissions), `mcpTool($tool, $args)` (against `HecklerServer`), `parityGaps()` (add internal actions to `$internal`), trait `RebootsWithConfig` (`$this->rebootWith([...])`). `uses(TestCase)` applies to `Feature` only; `tests/Unit` stays framework-free. `TestCase::be()` also signs in to the `api` guard.
- ArchTest already enforces (on empty sets today): actions take Data and are final, Data has rules, parity, action event pairs, writes in transactions, model lifecycle events, requests never `Data::from(`, models have policies in `heckler.policies`, no literal table names, no default connection (`DB::`, `ConnectionInterface`), no `class_exists`/`interface_exists`/`enum_exists`/`trait_exists` anywhere in `src`, and the AC 4 boundaries.

### Decisions (decided during build, pending owner review)

1. **MCP route `mcp/heckler`, not `api/mcp/heckler`.** AC 34/80 say `api/mcp/heckler`, but AC 81 requires `ConfigShape::assertFollowsSuitePattern()` to pass, and Keystone's ConfigShape requires `mcp.web.route = mcp/{key}`; every suite package uses `mcp/{key}`. Followed the suite (and AC 81). The JSON API keeps `api/heckler`.
2. **`heckler.enabled` off turns every switch off**, not only `feedback`, so no caller can forget to check the master switch.
3. **`organizationUsing` signature**: the closure returns a `Model`, an `array{type, id, name?}` or null; `organizationFor()` normalises it to `Support\Organization` (a new file outside the group's list).
4. **Host redaction rules accumulate** (each `redactUsing()` call adds one, run in order); their count is the number of new `[redacted:` markers.
5. **Hook getters take `Model`/`UnitEnum`**, not `ReportModel`/`PublicStatus`, because those classes do not exist yet. Later groups may narrow the docblocks.
6. **`gateUsing()` takes a non-nullable `Closure`.** PHPStan 2 rejects assigning a nullable closure whose parameter is `?Authenticatable` to the same-typed property (a false positive), so there is no "clear the gate" call; tests get a fresh app anyway.
7. **Domain boundary detail.** Triage is banned from Tracker `Services`, `Drivers`, `Rendering`, `Testing` and its provider, so it may use Tracker `Contracts`, `Values`, `Enums` and `Exceptions` (the rate-limit exception travels through the search tool). Sync is banned from Report `Models`, `Http`, `Mcp`, `Jobs`, `Listeners`, `Notifications`, `Console`, `Policies`, `Support` and the provider, so it may use Report `Actions`, `Data`, `Events` and `Enums`. Group 7: the reconcile command must list stale reports through a Report action, not `ReportModel` directly. Attachment may use Report (spec doesn't forbid it). Report may not use Sync.
8. **`types.*.tracker_type` is one string**, the Jira issue type, rather than a per-driver map; a later driver can read a map if a host gives one.
9. **`policies` is `[]`** for now: naming classes that don't exist would fail PHPStan. Group 4 adds `ReportModel => ReportPolicy` (and the attachment model's policy, Group 3/4); the ArchTest will then demand them.
10. **Invalid `filing.mode` / `include_reporter` throw `InvalidConfigurationException`** (a `HecklerException`, status 500) from `HecklerServiceProvider::boot()`.
11. **`heckler-views` publish tag** points at `resources/views` (Group 9 creates it). Publish tags also include the umbrella `heckler` tag, as Tarmac does.

### Deviations

None from the standards.

### Left undone / notes for later groups

- Keen history rule and audit hooks, the limiter, routes: Group 8 (the provider has no `registerHistoryRule()` yet).
- The ext-gd boot check for attachments: Group 3.
- No `resources/views`, `database/factories`, migrations yet.

## Group 2: Tracker domain

Status: done. `composer test` green (PHPStan 0 errors, Pint passed, type coverage 100%, Pest 235 passed / 604 assertions).

### Files added or changed

- `src/Domains/Tracker/Contracts/{Tracker, LinksIssues, UploadsAttachments, ReceivesWebhooks, NativeIdempotency, MapsPriority, RedactsContent}.php`
- `src/Domains/Tracker/Enums/{TrackerCapability, IssueStateCategory, IssueResolution, IssueBlockType}.php` (the AC 52 capability matrix, with the `RedactsContent` row, is the `TrackerCapability` docblock)
- `src/Domains/Tracker/Values/{TrackerTarget, NewIssue, IssueSummary, IssueSnapshot, AttachmentUpload, IssueBody, IssueBlock, WebhookEvent}.php`
- `src/Domains/Tracker/Rendering/{AdfRenderer, MarkdownRenderer}.php`
- `src/Domains/Tracker/Exceptions/{TrackerException, TrackerRateLimitedException, TrackerNotConfiguredException, TrackerTargetViolationException, TrackerRequestFailedException}.php`
- `src/Domains/Tracker/Services/{TrackerManager, NullTracker}.php`
- `src/Domains/Tracker/Drivers/Jira/{JiraTracker, JiraSignatureValidator, JiraWebhookParser}.php`
- `src/Domains/Tracker/Testing/FakeTracker.php`
- `src/Domains/Tracker/TrackerServiceProvider.php` (bindings)
- `src/Heckler.php` (`extendTracker`, `fakeTracker`), `src/Facades/Heckler.php` (docblock)
- Outside the group's list: `config/heckler.php` (tracker banner: how `basic` addresses the site, the token cache), `tests/Pest.php` (`jiraFixture()` helper)
- Tests: `tests/Unit/Tracker/{AdfRendererTest, MarkdownRendererTest, IssueBodyTest, JiraSignatureValidatorTest, NullTrackerTest}.php`, `tests/Feature/Tracker/{JiraTrackerTest, TrackerManagerTest, FakeTrackerTest}.php`; fixtures `tests/Fixtures/Jira/*.json` (JSON only, so phpstan paths unchanged)

### Public APIs for later groups

Namespace prefix `RefactorCircus\Heckler\Domains\Tracker\`.

- `Contracts\Tracker`: `name(): string`, `target(): TrackerTarget`, `searchOpen(string $terms, int $limit): list<IssueSummary>`, `find(string $key): ?IssueSnapshot`, `findByIdempotencyKey(string $key): ?IssueSnapshot`, `create(NewIssue): IssueSnapshot`, `comment(string $key, IssueBody): string` (comment id), `supports(TrackerCapability): bool`. Resolve with `app(Tracker::class)` (a `bind`, so the configured driver is read per resolve).
- Capabilities (ask `supports()` first, then call): `LinksIssues::linkRelated($key, $relatedKey): void`; `UploadsAttachments::attach($key, AttachmentUpload): string`; `RedactsContent::redactIssue($key, IssueBody $notice): void`, `redactComment($key, $commentId, IssueBody $notice): void`; `MapsPriority::mapPriority(string $priority): ?string`; `NativeIdempotency` (marker); `ReceivesWebhooks`: `signatureValidator(): class-string<SignatureValidator>`, `deliveryHeader(): string`, `webhookHeaders(): list<string>`, `webhookSecret(): ?string`, `previousWebhookSecrets(): list<string>`, `parseWebhook(array $payload): ?WebhookEvent`. Group 7's `ChannelRegistrar` should build the channel from these, not from Jira config keys.
- `Enums\TrackerCapability` cases `LinksIssues|UploadsAttachments|ReceivesWebhooks|NativeIdempotency|MapsPriority|RedactsContent` (values snake_case), `contract(): class-string`. `IssueStateCategory` (`triage|backlog|unstarted|started|done|cancelled`, `isClosed()`), `IssueResolution` (`completed|not_planned|duplicate`).
- Values (all `final readonly`): `TrackerTarget(driver, key, id)`; `NewIssue(summary, IssueBody body, ?trackerType, list<string> labels, ?priority, idempotencyKey)`; `IssueSummary(key, summary, IssueStateCategory state, ?DateTimeImmutable created)`; `IssueSnapshot(id, key, ?url, state, ?resolution, ?stateName, ?DateTimeImmutable updated)` + `isOpen()`; `AttachmentUpload(name, mime, resource stream, size)`; `WebhookEvent(event, ?issueKey, ?issueId)`.
- `Values\IssueBody`: `IssueBody::make()->heading()->paragraph()->verbatim()->facts(array<string, ?string>)->list(list<string>)`, `append(IssueBody)`, `isEmpty()`, `toPlainText()` (null fact as "—"; for tests and fakes). Immutable: each call returns a new body.
- `Rendering\AdfRenderer::render(IssueBody): array` (ADF doc), `Rendering\MarkdownRenderer::render(IssueBody): string`, `MarkdownRenderer::escape()`, `fence()`.
- Exceptions (all extend `Exceptions\TrackerException` → `HecklerException`): `TrackerRateLimitedException(int $retryAfterSeconds)` (status 429, readonly `retryAfterSeconds`); `TrackerNotConfiguredException` (500; `missing($driver, $key, $env)`, `invalid(...)`, `unknownDriver($name, $available)`, `noTracker($operation)`; readonly `key`, `env`); `TrackerTargetViolationException` (422; `forKey($key, TrackerTarget)`, `forComment($key, $commentId)`; readonly `issueKey`); `TrackerRequestFailedException` (502; `forStatus`, `unreachable`, `unexpected`; readonly `httpStatus`; never carries a request or response body).
- `Services\TrackerManager` (singleton): `driver(?string $name = null): Tracker` (built per call, never cached), `defaultDriver()`, `extend($name, Closure(Container): Tracker)`, `names()`, `swap(?Tracker)` (what `fakeTracker()` uses).
- `Services\NullTracker` (`NAME = 'null'`), `Drivers\Jira\JiraTracker` (`NAME = 'jira'`, `KEY_PATTERN`, `DELIVERY_HEADER = 'X-Atlassian-Webhook-Identifier'`), `Drivers\Jira\JiraSignatureValidator` (Impex `SignatureValidator`; reads `X-Hub-Signature` itself, `HEADER` const; uses `ChannelConfig::secrets()`), `Drivers\Jira\JiraWebhookParser::parse(array): ?WebhookEvent`.
- `Heckler::extendTracker(string $name, Closure(Container): Tracker)`, `Heckler::fakeTracker(list<TrackerCapability> $capabilities = [], string $name = 'fake'): FakeTracker`.
- `Testing\FakeTracker` (target key `FAKE`, `name()` = `fake` by default, created keys `FAKE-1`, `FAKE-2`, …):
  - seed and drive: `seed($key, IssueStateCategory $state = Unstarted, ?IssueResolution = null, string $summary = '', ?string $idempotencyKey = null): IssueSnapshot`; `transition($key, IssueStateCategory, ?IssueResolution = null)` (a closed state with no resolution gets `completed`); `lose($key)` (deleted/moved out: `find()` null, writes refused); `failNext(Throwable)`; `rateLimitNext(int $seconds = 60)` (the next call of any method throws, once); `withWebhookSecret(?string, list<string> $previous = [])`.
  - only seeded/created issues are in the target; writes to others throw `TrackerTargetViolationException` like a real write guard. `searchOpen()` returns every open seeded issue (term-insensitive) up to the limit; empty terms give `[]`.
  - recordings: `created(): list<NewIssue>`, `comments()` (`{key, body, id}`), `links()` (`{key, related}`), `attachments()` (`{key, file, id}`), `redactions()` (`{key, commentId, notice}`), `searches()` (`{terms, limit}`).
  - assertions: `assertCreated(?Closure(NewIssue): bool)`, `assertCommented(?string $key = null, ?Closure(IssueBody): bool)`, `assertLinked(?string $key = null, ?string $related = null)`, `assertNothingWritten()`.
  - It implements every capability interface, but `supports()` is true only for those given; webhooks use Jira's validator and payload parser.
- Tests: `jiraFixture(string $name, array $overrides = [])` in `tests/Pest.php` loads `tests/Fixtures/Jira/{name}.json` merged with overrides (`token`, `issue`, `issue-moved`, `search`, `created`, `comment`, `attachments`, `rate-limited`, `webhook-issue-updated`).

### Decisions (decided during build, pending owner review)

1. **`basic` auth addresses the site when there is no `cloud_id`.** OAuth always uses `{gateway_url}/{cloud_id}/rest/api/3/` (AC 53). `basic` uses the gateway too when `cloud_id` is set (scoped API tokens work only there), else `{site_url}/rest/api/3/`, which classic unscoped API tokens need. With neither set it throws `TrackerNotConfiguredException` naming `HECKLER_JIRA_CLOUD_ID (or HECKLER_JIRA_SITE_URL …)`. Documented in the config banner.
2. **`NewIssue::$priority` is Heckler's priority key** (`low|normal|high|urgent`), a plain string because Tracker may not import Report's `Priority` enum. The driver maps it through `MapsPriority::mapPriority()` (Jira: `tracker.jira.priority_map`); an unmapped key sets no priority. FileReportAction passes null when `triage.apply_priority` is off.
3. **`NewIssue::$labels` are extra config labels.** Jira always adds `tracker.jira.labels` and the idempotency label `{reference_label_prefix}{key}` itself; FileReportAction should pass `[]` (or config-derived labels only, never report text).
4. **`IssueSummary::$state` is an `IssueStateCategory`**, not a raw name; `IssueSnapshot::$stateName` is nullable (null right after `create()`, which builds its snapshot from the create response as `unstarted` rather than spending a second request).
5. **`TrackerTarget::$id` for Jira is the cloud id** (the site URL with basic auth and no cloud id).
6. **Jira state mapping details**: status category `undefined` → `triage`, any unknown category → `unstarted`; a `done` issue with no resolution → resolution `completed`; resolution `Duplicate` → `cancelled` + `duplicate`, other cancelled resolutions → `not_planned`; comparison is case-insensitive.
7. **Extra exception classes**: abstract `TrackerException` (domain base) and `TrackerRequestFailedException` (wrapped vendor errors and unreachable Jira; message names operation and HTTP status only). An unknown driver, an invalid `auth.driver` and a write on the null tracker are all `TrackerNotConfiguredException`. Target violations are status 422.
8. **A redirect is a failure.** With `withoutRedirecting()`, a 3xx answer throws `TrackerRequestFailedException`; only 404 means absent.
9. **The write guard uses the key Jira answers with** (`find()`'s snapshot key) for the write; `linkRelated()` guards both keys. `redactComment()` refuses a non-numeric comment id without a request.
10. **`Retry-After`** accepts seconds or an HTTP date; a 429 without it waits 60 seconds. The token endpoint's 429 is a rate limit too.
11. **Search** clamps `maxResults` to 100; an empty term list or a limit below 1 sends nothing. The idempotency lookup orders by `created ASC` so the first issue created wins.
12. **Webhook store headers are the delivery id only** (`X-Atlassian-Webhook-Identifier`): Jira sends the event type in the body (`webhookEvent`), not a header. The parser keeps only the issue key (Jira key pattern), the numeric id and a sanitised event name (else `unknown`). Group 7: `find()` takes keys only, so use `issueKey`.
13. **`FakeTracker`** lives in `src` (it uses `PHPUnit\Framework\Assert`, like Laravel's fakes), and `fakeTracker()` takes an optional `$name` so a test can make it answer as `jira`.

### Deviations

- `data/value-objects` says value objects use `public private(set)` properties with fluent setters and live in `Data/`. The spec (AC 47, 49) and the brief ask for readonly values in `Tracker\Values`; `IssueBody` is readonly and its fluent methods return a new body. Followed the spec.

### Left undone / notes for later groups

- Nothing in the group is left undone. No live Jira call is made anywhere; everything runs on `Http::fake` with `preventStrayRequests()`.
- Group 6: build bodies with `IssueBody` only; put customer text in `verbatim()` (the renderers never interpret it). Catch `TrackerRateLimitedException` for `release()`; `TrackerTargetViolationException` for a reviewer's out-of-target duplicate key.
- Group 7: `ChannelRegistrar` resolves the configured driver at boot; `JiraTracker::supports()` and the webhook getters read no required config, so they do not throw on a host that has not finished configuring Jira.
