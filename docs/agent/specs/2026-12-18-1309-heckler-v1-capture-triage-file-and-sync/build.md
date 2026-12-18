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

## Group 3: Attachment domain

Status: done. `composer test` green (PHPStan 0 errors, Pint passed, type coverage 100%, Pest 298 passed / 769 assertions; 63 of them in `tests/Feature/Attachment`).

### Files added or changed

- `database/migrations/2026_12_18_000000_create_heckler_tables.php`: **the one Heckler migration (AC 9). It creates the attachments table only; Group 4 adds the reports table to this same file** (before the attachments table in `up()`, after it in `down()`). It uses `Tables::name()` and `getConnection(): Tables::connection()`. `database/migrations/.gitkeep` deleted.
- `database/factories/AttachmentModelFactory.php` (states `clean()`, `infected()`; row only, writes no file).
- `src/Domains/Attachment/Models/AttachmentModel.php`
- `src/Domains/Attachment/Events/Attachment{Retrieved,Creating,Created,Updating,Updated,Saving,Saved,Deleting,Deleted,Replicating}Event.php` (lifecycle) and `{AttachmentsStoring,AttachmentsStored,AttachmentScanning,AttachmentScanned}ActionEvent.php`
- `src/Domains/Attachment/Enums/ScanStatus.php`, `Values/ScanResult.php`, `Exceptions/ImageSupportMissingException.php`
- `src/Domains/Attachment/Actions/{StoreAttachmentsAction, ScanAttachmentAction}.php`, `Jobs/ScanAttachmentJob.php`
- `src/Domains/Attachment/Support/{MimeSniffer, ImageSanitiser, AttachmentName, AttachmentRules}.php`
- `src/Domains/Attachment/Policies/AttachmentPolicy.php`
- `src/Domains/Attachment/AttachmentServiceProvider.php` (boot GD check)
- Outside the group's list: `config/heckler.php` (`policies` gets `AttachmentModel::class => AttachmentPolicy::class`, with `use` lines at the top); `tests/Pest.php` (`StoreAttachmentsAction` and `ScanAttachmentAction` in `$internal` of `parityGaps()`; new helper `testImage()`); `tests/Feature/PackageTest.php` (the connection test resets `heckler.database.connection` at its end, since the migration now rolls back on that connection).
- Tests: `tests/Feature/Attachment/{StoreAttachmentsTest, ScanAttachmentTest, AttachmentModelTest, AttachmentBootTest}.php`

### Public APIs for later groups

Namespace prefix `RefactorCircus\Heckler\Domains\Attachment\`.

- `Models\AttachmentModel` (ulid `id`, `HasUlids`, `MassPrunable`, `getConnectionName()` → `Tables::connection()`): columns per AC 8; casts `scan_status` → `ScanStatus`, `scanned_at` datetime, `size`/`width`/`height` int. New rows default to `pending`. `isImage()`, `contents(): ?string`, `prunable()` (older than `retention.attachment_days`; null keeps all, 0 prunes all), `pruneAll()` (files first, then rows, in chunks; fires `ModelsPruned`), **`AttachmentModel::purge(Builder $query, int $chunkSize = 1000): int`**, which deletes the files and the rows the query matches. Group 4 should call it from `ReportModel`'s pruning and Group 9 from forget, e.g. `AttachmentModel::purge(AttachmentModel::query()->whereIn('report_id', $ids))`. No `report()` relation yet: Group 4 adds `ReportModel::attachments()` (`hasMany(AttachmentModel::class, 'report_id')`) and may add the inverse `belongsTo` here.
- `Actions\StoreAttachmentsAction::execute(string $reportId, list<UploadedFile> $files): Eloquent\Collection<int, AttachmentModel>`. It refuses with a `ValidationException` keyed `attachments` (attachments off, more than `max_files`) or `attachments.{i}` (unreadable, over `max_kilobytes`, sniffed type not allowed or not matching the extension, SVG/HTML, unreadable image, over `max_dimension`). It checks every file before writing any. It writes to `attachments.disk` at `heckler/attachments/{40 random}.{ext}` (private visibility), creates the rows in `Tables::db()->transaction()`, removes written files if the insert throws, and dispatches `ScanAttachmentJob` per file with `afterCommit()`. `FIELD = 'attachments'`. An empty list stores nothing. **Group 4:** call it inside the submit transaction. If the *outer* transaction rolls back after this action returned, its files stay on disk (no rows point at them), so validate the attachments before any other write in submit, or clean up in your catch.
- `Actions\ScanAttachmentAction::execute(AttachmentModel): AttachmentModel`: no scanner gives `unscanned`; a `ScanResult` gives its status; a scanner that throws or returns anything else gives `error`. It sets `scanned_at`.
- `Jobs\ScanAttachmentJob(string $attachmentId)`: on `pipeline.connection`/`pipeline.queue`, `tries` from `pipeline.tries`. It skips a missing or already settled attachment.
- `Enums\ScanStatus` (`pending|clean|infected|unscanned|error`): `isSettled()`, `isForwardable(bool $requireCleanScan)` (true: clean only; false: clean, unscanned, error), `results()`. Group 6 (AC 20): wait while any is `Pending`, forward those `isForwardable(config('heckler.attachments.require_clean_scan'))`, and flag the report on `Infected` (the scan itself does not flag the report, because Attachment knows no report).
- `Values\ScanResult` (`final readonly`, `status`): `ScanResult::clean()`, `infected()`, `error()`; a constructor with `pending`/`unscanned` throws `InvalidArgumentException`. Host scanner signature: `Heckler::scanAttachmentsUsing(fn (AttachmentModel $a): ScanResult => ...)`.
- `Support\AttachmentRules::forUpload(string $field = 'attachments'): array<string, list<string>>`: off gives `['attachments' => ['prohibited']]`; on gives `nullable|array|max:{max_files}` plus `attachments.*` `file|max:{max_kilobytes}|extensions:{allowed}`. **Group 4's `SubmitReportData::rules()` merges this.** `AttachmentRules::integer($config, $key, $default)` reads a positive limit.
- `Support\MimeSniffer`: `TYPES` (token → mime and extensions: `png`, `jpeg` (jpg/jpeg), `webp`, `pdf`, `txt`), `NEVER` (svg, html, xhtml, xml), `sniff()`, `accept($bytes, $ext, $allowed): ?string`, static `extensions($allowed)`.
- `Support\ImageSanitiser(?bool $gdAvailable = null)`: `isSupported()`, `sanitise($bytes, $mime): ?string` (GD re-encode; JPEG quality 90, alpha kept for PNG/WebP).
- `Support\AttachmentName::sanitise(string $name, string $extension): string` (base name, strips `\p{C}` and `<>:"|?*`, trims dots/spaces, max 120 keeping the extension, `attachment.{ext}` when nothing is left).
- `Policies\AttachmentPolicy`: `viewAny` needs `view_any`; `view` needs `view_any` and refuses `infected` to everyone.
- Events: `AttachmentsStoringActionEvent(string $reportId, int $count)`, `AttachmentsStoredActionEvent(string $reportId, list<string> $attachmentIds)`, `AttachmentScanningActionEvent(string $attachmentId, string $reportId)`, `AttachmentScannedActionEvent(string $attachmentId, string $reportId, ScanStatus $status)`. They hold ids only, never names (AC 25). Group 8's Keen hooks have nothing to redact on them.
- Tests: `testImage(string $format = 'png', int $width = 4, int $height = 3): string` in `tests/Pest.php` (GD-drawn PNG/JPEG/WebP bytes) for upload tests: `UploadedFile::fake()->createWithContent('a.png', testImage())`.

### Decisions (decided during build, pending owner review)

1. **Owner access to attachments is left to Group 4/8.** `AttachmentPolicy::view` grants only `view_any` holders (never an infected file), because no `ReportModel` exists yet. AC 31 also lets the report's owner download clean files. Group 4/8 should add `|| ($attachment->scan_status === Clean && $this->allowsOn($user, 'view', $attachment->report))` once the relation exists, or authorise the download route on the report.
2. **Mass pruning deletes files in `pruneAll()`, not `pruning()`.** Laravel's `MassPrunable` deletes in bulk and never calls `pruning()` (Impex's `ArtifactModel` makes the same point), so the model overrides `pruneAll()` to delete each chunk's files and then its rows, and exposes `AttachmentModel::purge()` for report pruning and erasure. Pruning deletes the row as well as the file.
3. **The GD seam is the bound `ImageSanitiser`.** `AttachmentServiceProvider::boot()` asks `ImageSanitiser::isSupported()` (`extension_loaded('gd')` by default), and tests bind `new ImageSanitiser(gdAvailable: false)`. It throws `ImageSupportMissingException` (a `HecklerException`, 500, in `Attachment/Exceptions`). The action also throws it at run time when GD is gone.
4. **A scanner failure records `error`.** A throwing scanner or a non-`ScanResult` answer is `error`, and the exception is not reported, because it may quote the file. The job does not retry an `error`. Hosts that want retries can throw from their own queue logic or return `error` and rescan.
5. **Allowed types are tokens mapped in `MimeSniffer::TYPES`.** `jpeg` accepts `.jpg` and `.jpeg`. A token the map doesn't know is ignored, and `svg`/`html` in config are ignored as well (never accepted). Stored files get the sniffed type's canonical extension.
6. **Action events carry ids, not models**, so no attachment name reaches Keen, queues or listeners (AC 25).
7. **The scan job runs on the pipeline queue settings** (`heckler.pipeline.connection/queue/tries`). There is no separate attachments queue key.
8. **The size check is on the bytes read** (`max_kilobytes * 1024`), before re-encoding. The stored `size` and `sha256` are those of the file as stored (after stripping).

### Deviations

- `actions/actions-events` ("Input is an `{Action}Data` object, never an array"): `StoreAttachmentsAction::handle(string $reportId, array $files)` takes the report id and a list of `UploadedFile`, as the task brief specifies. Uploaded files don't round-trip through a Data object, and the upload field's rules live in `AttachmentRules::forUpload()` for Group 4's `SubmitReportData`. `ScanAttachmentAction` takes the bound model, which the standard allows.
- `data/value-objects` (`public private(set)` in `Data/`): `ScanResult` is a `final readonly` value in `Attachment/Values`, as the spec's Design section places it (the same deviation as Group 2's tracker values).

### Left undone / notes for later groups

- Nothing in the group is left undone.
- Group 4: add the reports table to the migration file above; give `ReportModel::attachments()`; merge `AttachmentRules::forUpload()` into `SubmitReportData::rules()`; call `AttachmentModel::purge()` from report pruning; consider the policy owner path (decision 1).
- Group 6: AC 20 (wait for scans, forward only forwardable, flag on infected) reads `scan_status`; upload with `$attachment->contents()` / `Storage::disk($a->disk)->readStream($a->path)` and record `tracker_attachment_id`.
- Group 8: the download route (AC 31) serves `mime` with `nosniff`/`no-store`, and must refuse `infected` (the policy already does) and `pending`/`unscanned` to non-`view_any` users.

## Group 4: Report model and actions

Status: done. `composer test` green (PHPStan 0 errors, Pint passed, type coverage 100.0%, Pest 555 passed / 1279 assertions; 257 of them in `tests/Feature/Report`).

### Files added or changed

- `database/migrations/2026_12_18_000000_create_heckler_tables.php`: the reports table (AC 5 columns and indexes, plus `message_hash` and `decision`, below), created before attachments and dropped after them.
- `database/factories/ReportModelFactory.php`
- `src/Domains/Report/Enums/{ReportStatus, PublicStatus, TriageOutcome, Sentiment, Priority, Flag}.php`
- `src/Domains/Report/Models/ReportModel.php`
- `src/Domains/Report/Events/Report{Retrieved,Creating,Created,Updating,Updated,Saving,Saved,Deleting,Deleted,Replicating}Event.php` (lifecycle) and `Report{Submitting,Submitted,Approving,Approved,Dismissing,Dismissed,Retrying,Retried,ConsentUpdating,ConsentUpdated}ActionEvent.php`
- `src/Domains/Report/Data/{SubmitReportData, ApproveReportData, UpdateContactConsentData}.php`
- `src/Domains/Report/Support/{PublicStatusResolver, ReportContext, Pipeline, PublicNote}.php`
- `src/Domains/Report/Actions/{SubmitReportAction, ApproveReportAction, DismissReportAction, RetryReportAction, UpdateContactConsentAction}.php`
- `src/Domains/Report/Policies/ReportPolicy.php`
- Outside the group's list: `src/Domains/Report/Exceptions/InvalidStatusTransitionException.php` (new); `src/Support/Policies/Policy.php` (new shared base, the Tarmac pattern: `holds()` honours `authorization.enabled`); `src/Domains/Attachment/Policies/AttachmentPolicy.php` (now extends it, owner path added); `src/Domains/Attachment/Models/AttachmentModel.php` (`report()` belongsTo); `config/heckler.php` (`policies` gets `ReportModel::class => ReportPolicy::class`); `tests/Pest.php` (the five report actions in `$internal` of `parityGaps()` with a `TODO Group 8`, new helper `fakePipeline()`).
- Tests: `tests/Feature/Report/{StatusTest, ReportModelTest, SubmitReportTest, ApproveReportTest, DismissReportTest, RetryReportTest, ConsentTest, PruneTest}.php`

### Public APIs for later groups

Namespace prefix `RefactorCircus\Heckler\Domains\Report\`.

- `Enums\ReportStatus`: `transitions(): list<self>`, **`canTransitionTo(self): bool` (the single source, AC 6)**, `isTerminal()`, `isFiled()` (filed, resolved), `isInFlight()` (triaging, filing), static `awaitingAction()` (the SLA statuses), `resting()` (dismissed, resolved, filed), `approvable()`, `values(list<self>): list<string>`. `PublicStatus` (`received|under_review|planned|in_progress|completed|closed`), `TriageOutcome` (`new|duplicate`), `Sentiment`, `Priority` (`low|normal|high|urgent`), `Flag` (`spam|abuse`; "none" is null on the row). Group 5: Triage may not import these (ArchTest), so `TriageDecision` carries plain strings or its own enums and Group 6 maps them.
- `Models\ReportModel` (ulid, lowercase like attachments; casts per AC 5 incl. Tracker's `IssueStateCategory`/`IssueResolution`; route key `reference`):
  - **Every `update()`/`save()` that changes `status` is checked against `canTransitionTo()`** (an `updating` hook throws `Exceptions\InvalidStatusTransitionException`, a 500 `HecklerException`). Creating a row may use any status (factories).
  - **`public_status` is derived on every save** by `PublicStatusResolver`, whatever is written to it. Group 7: change `issue_state`/`status` and save; compare `getOriginal('public_status')` to detect a change for `ReportPublicStatusChangedActionEvent`.
  - **`claim(ReportStatus|list<ReportStatus> $from, ReportStatus $to, array $attributes = [], bool $countAttempt = false): bool`**: one conditional `UPDATE … WHERE id = ? AND status IN (from)`, setting `status`, the derived `public_status` (computed from the model with `$attributes` applied) and `$attributes` (raw values; enums and arrays, stored as JSON, allowed), incrementing `attempts` when asked. True on 1 row (the model is refreshed), false when the report moved on. Throws `InvalidStatusTransitionException` if any `$from` cannot move to `$to`. Group 6: TriageReportJob `claim([Received, Deferred, Failed], Triaging, countAttempt: true)`; FileReportJob's own claim per AC 19 (note `filing → filing` is not a transition in AC 6, so claim from the pre-filing statuses or increment attempts with a plain conditional update and no status change).
  - `attachments()` hasMany; `AttachmentModel::report()` belongsTo.
  - static `newReference()` (`reference_prefix` limited to 14 chars + uppercase ULID), `hashMessage(string)` (sha256 of lower-cased, squished text), `morphOf(Authenticatable): array{type, id}` (morph class + key, or class + auth identifier for non-Eloquent users), `isOwnedBy(?Authenticatable)`.
  - Scopes: `ownedBy(Authenticatable)`, `whereOverdue(bool $overdue = true)`, `olderThanHours(int)`. Accessors `age_hours` (whole hours since `submitted_at`) and `overdue` (status in `awaitingAction()` and `submitted_at` older than `sla.review_hours`). Group 8: AC 27 filters `overdue` and `older_than_hours` map to these.
  - `prunable()` / `pruneAll()` per AC 10; attachments go through `AttachmentModel::purge()`.
- `Support\PublicStatusResolver` (resolve from the container): `forReport(ReportModel, ?ReportStatus $status = null)`, `resolve(ReportStatus, bool $triaged, bool $hasIssue, ?IssueStateCategory, ?PublicStatus $current)`, `forIssueState(IssueStateCategory)`; `DEFAULT_MAP`.
- `Support\ReportContext::capture(SubmitReportData, Authenticatable): ReportContext` (readonly `surface`, `server`, `page`, `userAgent`, `organization`), static `page(?string, bool $stripQuery = true)`.
- **`Support\Pipeline`** (the seam for Group 6): `dispatchTriage(ReportModel): void`, `dispatchFiling(ReportModel): void`, no-ops today, resolved by constructor injection. **Group 6: fill both in with `TriageReportJob::dispatch($report->id)->afterCommit()` / `FileReportJob::…`** (the actions call it after their transaction). Tests bind a recording double with `fakePipeline()` (`->triage`, `->filing` list references).
- `Support\PublicNote::prepare(?string): ?string` (trim, null when blank, redacted while `redaction.at_rest`), `MAX_LENGTH = 500`.
- Data:
  - `SubmitReportData(message, ?type, contactConsent = false, ?page, ?array metadata, ?array attachments, ?server)` with `rules()` per AC 13 (message trimmed length via a closure rule, metadata keys `METADATA_KEY`, at most `MAX_METADATA_KEYS`, values `metadata.*` string ≤200) merged with `AttachmentRules::forUpload()`. **`server` has no rule**, so client input never fills it; Group 8's MCP request builds with `SubmitReportData::fromValidated([...$this->validated(), 'server' => $serverName])`.
  - `ApproveReportData(?type, ?summary, ?Priority priority, ?TriageOutcome decision, ?duplicateOf, ?publicNote)`; `duplicate_of` required with `decision=duplicate` and prohibited otherwise.
  - `UpdateContactConsentData(bool contactConsent)` (required boolean).
- Actions (`app(X::class)->execute(...)`):
  - `SubmitReportAction::execute(SubmitReportData, Authenticatable): ReportModel`. Guards in order: links, repeat, per-user rate, per-organization rate (all `ValidationException` on `message`); limiter keys `heckler:submit:{user|organization}:{sha256 of morph}`, hit only after the report is stored. The report insert and `StoreAttachmentsAction` run in one `Tables::db()->transaction()`; a refused attachment rolls the report back, and files of a rolled-back transaction are deleted. It does not consult the `feedback`/`submit` switches (the request, the tool's `shouldRegister()` do, per the Design notes).
  - `ApproveReportAction::execute(ReportModel, ApproveReportData, Authenticatable $reviewer): ReportModel` → `filing`, `Pipeline::dispatchFiling()`.
  - `DismissReportAction::execute(ReportModel, ?string $reason = null, ?string $publicNote = null): ReportModel`.
  - `RetryReportAction::execute(ReportModel): ReportModel`; constants `TRIAGE`, `FILING`.
  - `UpdateContactConsentAction::execute(ReportModel, UpdateContactConsentData, Authenticatable): ReportModel`.
  - All guards are `ValidationException` keyed `report` (status, filing not allowed, lost race, not the owner), `message` (abuse guards), `reason`/`public_note` (lengths).
- Events (AC 25: ids, reference, enums and flags only; never message, metadata, page, public note or reporter): `ReportSubmittingActionEvent(type, contactConsent, attachmentCount)`, `ReportSubmittedActionEvent(reportId, reference)` (Group 6's `StartReportPipeline` listens here), `ReportApprovingActionEvent(reportId, reference, ?decision)`, `ReportApprovedActionEvent(reportId, reference)`, `ReportDismissingActionEvent(reportId, reference, ?reason)`, `ReportDismissedActionEvent(reportId, reference, PublicStatus from, PublicStatus to, bool hasPublicNote)` (Group 9's notifier reads the note from the row), `ReportRetryingActionEvent(reportId, reference)`, `ReportRetriedActionEvent(reportId, reference, stage)`, `ReportConsentUpdatingActionEvent` / `ReportConsentUpdatedActionEvent(reportId, reference, contactConsent)`.
- `Policies\ReportPolicy`: `viewAny` (view_any), `view` (owner or view_any), `create` (submit), `updateConsent` (owner only, always), `approve`/`retry`/`dismiss` (manage). `AttachmentPolicy::view`: never infected; view_any reads the rest; the report's owner reads a `clean` file only. `Support\Policies\Policy::holds()` passes every signed-in user while `heckler.authorization.enabled` is off.

### Decisions (decided during build, pending owner review)

1. **`message_hash` column** (`char(64)`, index `[user_type, user_id, message_hash]`) for the repeat guard, rather than hashing the user's recent rows on every submit. It holds the normalised SHA-256 (lower case, whitespace squished) of the message as sent, before any at-rest redaction.
2. **`decision` json column** holds the decision filing acts on: `{outcome: new|duplicate, duplicate_of: ?string, related_to: ?string, by: triage|review}`. Triage (Group 6) writes it with `by: triage`; approval rewrites it with `by: review`. `outcome`/`related_key`/`issue_key` stay the *result* of filing. FileReportJob rebuilds `TriageDecision` from `decision` plus the `type`, `sentiment`, `priority`, `flag`, `summary` and `reasoning` columns. A reviewer's `new` keeps triage's `related_to`; a reviewer's `duplicate` clears it.
3. **Reviewer overrides write the columns**: `type` (the reporter's original is overwritten on approval only; `suggested_type` keeps triage's view), `summary`, `priority`, `public_note`.
4. **Approve also refuses the `null` tracker** (`app(Tracker::class)->name() === 'null'`), keyed `report`, beside `filing.enabled` and the `filing` switch: there is nothing to file into.
5. **The dismiss reason is not stored on the row**; it travels on `ReportDismissingActionEvent` for the audit log. The public note is stored (redacted at rest when on) and never carried on events.
6. **Retry routing.** Never triaged (`triaged_at` null) → triage; a stale `triaging` report is released to `received` first so `TriageReportJob` can claim it; `deferred`/`failed` stay put for the triage job to claim. Triaged → filing; `deferred`/`failed` move to `filing` first (as an approval does) and clear `last_error`; a stale `filing` report is dispatched again as it is. Stale means `updated_at` older than `pipeline.stale_after_minutes`.
7. **Public status derivation details**: `triaging` counts as `under_review` only when the report was triaged before (a retry); `deferred`/`failed` likewise; `filing` is `under_review`. A filed report whose issue state is unknown (the issue was lost) keeps its previous public status. A config map entry that is missing or not a `PublicStatus` falls back to the default for that entry.
8. **`public_status` is derived by the model on every save** and by `claim()`, so no caller types it in (AC 7).
9. **`redactions` is counted on every submit**, whether or not `redaction.at_rest` replaces the text, so the inbox shows that a report holds something sensitive.
10. **Pruning**: `retention.days = 0` prunes the resting reports at once and nothing else (the "twice that" rule is skipped, or every report would go). Ages are measured from `created_at`. As in Group 3, `MassPrunable` never calls `pruning()`, so `pruneAll()` deletes each chunk's attachments through `AttachmentModel::purge()` and then the rows.
11. **SLA age** is measured from `submitted_at`, not from when the report entered its current status.
12. **Consent** is an action guard too: a non-owner gets a `ValidationException` keyed `report`, whatever their abilities. `contact_consent_at` records every change (give or withdraw). `UpdateContactConsentData` added (not in the task list) so the action takes Data.
13. **Rate-limit keys hash the morph** (`sha256`), so no reporter identity sits in cache keys; a refused submit does not count against the rate.
14. **`Support\Policies\Policy` base** (Tarmac's pattern) is shared by both policies; with authorization off every signed-in user holds every ability, so non-infected attachments are served to anyone signed in.
15. **`server` context** comes from the MCP request through `SubmitReportData::$server` (no validation rule, so clients cannot set it); laravel/mcp binds no server name in the container.

### Deviations

- `models/lifecycle-events` / AC 10 wording ("through the model's `pruning()` hook"): mass pruning cannot call `pruning()`; `pruneAll()` is overridden instead (same as Group 3's attachments).
- `actions/actions-events` ("the starting event carries the input"): `ReportSubmittingActionEvent` carries the type, the consent flag and the attachment count, not the `SubmitReportData`, because AC 25 forbids the message, metadata, page and reporter on events. Finished events carry ids and the reference, not the model, for the same reason.
- `actions/actions-events` (input is a Data object): `DismissReportAction` takes `?string $reason, ?string $publicNote` and `RetryReportAction` only the model, as AC 22/23 specify; lengths are guarded in the action.

### Left undone / notes for later groups

- Nothing in the group is left undone.
- Group 6: fill `Support\Pipeline`; write `decision` and the classification in TriageReportJob; claim with `ReportModel::claim()`; FileReportAction records `outcome`, issue fields, `issue_comment_id` and `status = filed` in one update (or `claim(Filing, Filed, [...])`, which derives the public status).
- Group 8: remove the five report actions from `$internal` in `tests/Pest.php`; the requests check the `feedback`/`submit` switches and `submissions.enabled` (the action does not); `ReportPolicy` abilities are `viewAny`, `view`, `create`, `updateConsent`, `approve`, `retry`, `dismiss`; the attachment route can authorise with `AttachmentPolicy::view` directly.
- Group 9: forget/export should use `ReportModel::query()->ownedBy($user)` and `AttachmentModel::purge()`.

## Group 5: Triage domain

Status: done. `composer test` green (PHPStan 0 errors, Pint passed, type coverage 100.0%, Pest 626 passed / 1476 assertions; 71 of them in `tests/Feature/Triage`).

### Files added or changed

- `src/Domains/Triage/Agents/HecklerTriageAgent.php`
- `src/Domains/Triage/Tools/SearchOpenIssuesTool.php`
- `src/Domains/Triage/Data/{TriageDecision, TriageReportData}.php`
- `src/Domains/Triage/Actions/TriageReportAction.php`
- `src/Domains/Triage/Contracts/Triager.php`, `Services/AgentTriager.php`, `Testing/FakeTriager.php`, `Support/Fence.php`
- `src/Domains/Triage/Events/{ReportTriagingActionEvent, ReportTriagedActionEvent}.php`
- `src/Domains/Triage/TriageServiceProvider.php` (bindings, Cortex registration)
- `src/Heckler.php` (`fakeTriage`), `src/Facades/Heckler.php` (docblock)
- Outside the group's list: `tests/Pest.php` (`TriageReportAction` in `$internal` of `parityGaps()`).
- Tests: `tests/Feature/Triage/{TriageDecisionTest, SearchOpenIssuesToolTest, TriageAgentTest, TriageReportActionTest}.php`

### Public APIs for later groups

Namespace prefix `RefactorCircus\Heckler\Domains\Triage\`.

- **`Actions\TriageReportAction`** (internal):
  - `execute(TriageReportData $data): TriageDecision`. It redacts `message` itself through `Support\Redaction\Redactor` (so the caller may pass the stored message, redacted at rest or not), keeps only the page's path, runs the `Triager` and returns the guarded decision. It writes nothing. It does not catch: a provider error and `Tracker\Exceptions\TrackerRateLimitedException` (a search hit the rate limit) reach the job.
  - **`failOpen(TriageReportData $data): ?TriageDecision`**: Group 6's job calls it after its last try (e.g. in the catch on `$this->attempts() >= $this->tries`, or in `failed()`). It gives `TriageDecision::untriaged($redactedMessage)` while `heckler.triage.fail_open` is on and null when off (the report should then go `failed`).
  - static `pagePath(?string $page): ?string`.
  - Events: `ReportTriagingActionEvent(?reference, type)`, `ReportTriagedActionEvent(?reference, outcome, ?duplicateOf, ?relatedTo, ?type, ?sentiment, ?priority, flag, triaged)`. No message, summary, reasoning or page.
- **`Data\TriageReportData(message, type, ?page = null, ?reference = null)`** (Keystone Data; `rules()`). `reference` is only for the events. Build it with `new` in the job: `new TriageReportData($report->message, $report->type, $report->page, $report->reference)`.
- **`Data\TriageDecision`** (`final readonly`, plain strings): `outcome` (`new|duplicate`), `?duplicateOf`, `?relatedTo`, `?type`, `?sentiment` (`negative|neutral|positive`), `?priority` (`low|normal|high|urgent`), `flag` (`none|spam|abuse`), `summary`, `reasoning`, `triaged` (false for `untriaged()`). The constructor refuses values outside the lists and keys that contradict the outcome (`InvalidArgumentException`).
  - `fromAgent(array $output, list<string> $candidateKeys, list<string> $types, string $reporterType, string $redactedMessage)`: the AC 42 guard.
  - `untriaged(string $fallbackSummary)`: `new`, flag `none`, no classification (type, sentiment, priority null), empty reasoning, summary `Str::limit(Str::squish($text), 100)`.
  - `asNew()`, `isDuplicate()`, `isFlagged()`, `toArray()` (keys `outcome, duplicate_of, related_to, type, sentiment, priority, flag, summary, reasoning, triaged`), `fromArray(array)` (the inverse; missing keys take defaults). Constants `OUTCOMES`, `SENTIMENTS`, `PRIORITIES`, `FLAGS`, `NO_FLAG`, `DEFAULT_PRIORITY`, `SUMMARY_MAX_LENGTH` (120), `REASONING_MAX_LENGTH` (1000).
  - **Group 6 maps** to the Report enums: `Sentiment::tryFrom($d->sentiment)`, `Priority::tryFrom(...)`, `$d->flag === TriageDecision::NO_FLAG ? null : Flag::from($d->flag)`, `TriageOutcome::from($d->outcome)`. The `decision` column can hold `['outcome' => …, 'duplicate_of' => …, 'related_to' => …, 'by' => 'triage']`; FileReportJob rebuilds with `TriageDecision::fromArray([...$row->decision, 'type' => …, …])`.
- `Agents\HecklerTriageAgent` (`NAME = 'heckler-triage'`, `#[LockedTools]`, `HasStructuredOutput`): constructor `(SearchOpenIssuesTool $search)`, `defaultInstructions()`, `defaultTools()` (exactly `[$search]`), `search()`, `schema()`, `maxSteps()`, `maxTokens()`, `timeout()` (from `heckler.triage.*`, defaults 6/1024/30), static `types(): array<string, string>` (key → label from `heckler.types`). Registered with Cortex from `TriageServiceProvider::register()` (`afterResolving(AgentRegistry)`) while `heckler.cortex.enabled` and the name is free.
- `Tools\SearchOpenIssuesTool` (`NAME = 'search-open-issues'`, bound with `bind`): `handle()` → `{"issues":[{key, summary, state, created}]}` (summary squished, cut to 200, fenced `<issue_summary>…</issue_summary>`; `created` ISO 8601 or null), `candidateKeys(): list<string>`, `rateLimit(): ?TrackerRateLimitedException`.
- `Contracts\Triager::triage(string $redactedMessage, string $type, ?string $pagePath): TriageDecision`, bound to `Services\AgentTriager` (static `prompt()` builds the fenced user prompt). `Support\Fence::wrap($tag, $text)`, `neutralise($tag, $text)`, `REPORT`, `ISSUE_SUMMARY`.
- **Fakes.** `Heckler::fakeTriage(array $decisions = []): Testing\FakeTriager`, entries `TriageDecision | array (fromArray) | Throwable (thrown)`; once the script runs out each report is `untriaged()`. Recordings `triaged()` (`{message, type, page}`, the message redacted); `assertTriaged(?Closure(string $message, string $type, ?string $page): bool)`, `assertTriagedTimes(int)`, `assertNothingTriaged()`. To exercise the agent and the guard, `HecklerTriageAgent::fake([...])` (laravel/ai's fake: arrays are structured answers, `Laravel\Ai\Responses\Data\ToolCall` entries run the search tool, a closure that throws is a provider error).

### Decisions (decided during build, pending owner review)

1. **The action redacts.** `TriageReportAction` runs the `Redactor` on the message itself (criterion 70/41), so no caller can forget; redacting text already redacted at rest is harmless. The fallback summaries (`fromAgent`, `failOpen`) use the redacted text.
2. **Triage-side values are strings checked against fixed lists** in `TriageDecision` (not enums of its own), because Triage may not import Report's enums; Group 6 maps them. `flag` keeps `none` as a value (the schema's enum); the row stores null for it.
3. **`untriaged()` carries no classification** (type, sentiment and priority null) and `triaged = false`, so Group 6 can tell a fail-open decision from a real one (and skip `suggested_type`).
4. **Fail-open lives on the action** as `failOpen(TriageReportData): ?TriageDecision`, which reads `triage.fail_open`; the job decides when its last try is.
5. **A `Triager` contract** (`AgentTriager`, `FakeTriager`) is the seam `fakeTriage()` swaps, mirroring `fakeTracker()`. Scripted decisions skip the guard.
6. **Tracker errors inside the search.** laravel/ai turns a tool's exception into a failed tool result the model reads, so an exception thrown by the tool never reaches the job. The tool therefore catches `TrackerException`, tells the model "decide without it", and keeps the first `TrackerRateLimitedException`, which `AgentTriager` rethrows after the run so the job can `release()`. Other tracker failures (request failed, not configured) let triage finish without candidates (any duplicate becomes `new`). This replaces Group 1's note that the rate-limit exception "travels through the search tool".
7. **Limits from config by method, not attribute.** `#[MaxSteps(heckler.triage.max_steps)]` cannot read config, so the agent implements `maxSteps()`, `maxTokens()` and `timeout()`, which laravel/ai 1.6 reads (`TextGenerationOptions::forAgent()`, `Promptable::getTimeout()`). `AgentTriager` also passes `timeout:`, `provider:` and `model:` to `prompt()` explicitly. A non-positive or non-numeric value falls back to the default.
8. **The fence holds the type and page too.** All three reporter-supplied values (type, page path, message) sit inside `<feedback_report>…</feedback_report>`; the preamble names the tags without writing them, so the prompt has exactly one opening and one closing tag. A tag inside the text (`<`, optional `/`, spaces, any case) becomes `[feedback_report` / `[/feedback_report`. Issue summaries from the search are fenced the same way as `<issue_summary>`.
9. **A published Cortex override is used verbatim**: the type list is not appended to it (the schema's `type` enum still lists the keys).
10. **Candidate keys are compared without case or surrounding spaces**, and the decision keeps the key as the search returned it.
11. **The summary limit is "at most 120"** characters (and reasoning 1000), as the schema's `maxLength`; clamping cuts without an ellipsis. The empty-summary fallback is `Str::limit(Str::squish($message), 100)` (with its `...`), as AC 42 writes it.
12. **Event names** `ReportTriagingActionEvent` / `ReportTriagedActionEvent` live in `Triage/Events` (the action is `TriageReportAction`, entity Report); `reference` is nullable because the action may run without one.

### Deviations

- `data/value-objects` (`public private(set)` in `Data/`): `TriageDecision` is `final readonly` with immutable `asNew()`, as the spec's Design section and the other domains' values (Groups 2 and 3).
- `actions/actions-events` ("the starting event carries the input"): `ReportTriagingActionEvent` carries the reference and type, not the `TriageReportData`, because AC 25 forbids the message and page on events.

### Left undone / notes for later groups

- Nothing in the group is left undone. No model or tracker is called: the agent runs on `HecklerTriageAgent::fake()`, the tracker on `fakeTracker()`.
- Group 6: TriageReportJob catches `TrackerRateLimitedException` → `release($e->retryAfterSeconds)`; any other `Throwable` → rethrow until the last try, then `failOpen()` (null → `failed`). Record `suggested_type` from `$decision->type` (null when untriaged), and map flags/priorities as above. A flagged decision parks at `flagged` (AC 43).
- Group 8: Keen's `AuditHooks` have nothing to redact on the triage events.

## Group 6: Pipeline and filing

Status: done. `composer test` green (PHPStan 0 errors, Pint passed, type coverage 100.0%, Pest 707 passed / 1914 assertions; 81 of them in the six new test files).

### Files added or changed

- `src/Domains/Report/Jobs/{TriageReportJob, FileReportJob}.php`, `src/Domains/Report/Jobs/Concerns/RunsOnThePipeline.php` (queue/tries/backoff from `heckler.pipeline`, `filingAllowed()`, `isLastTry()`, `errorCode()`, `logFailure()`)
- `src/Domains/Report/Listeners/StartReportPipeline.php`
- `src/Domains/Report/Actions/FileReportAction.php`
- `src/Domains/Report/Support/{IssueBodyBuilder, Pseudonym}.php`
- `src/Domains/Report/Events/ReportKeptInInboxActionEvent.php`
- Outside the group's list: `src/Domains/Report/Events/{ReportFilingActionEvent, ReportFiledActionEvent}.php` (AC 21's event pair); `src/Domains/Report/Support/Pipeline.php` (filled in); `src/Domains/Report/ReportServiceProvider.php` (listener registration); `tests/Pest.php` (`FileReportAction` in `$internal`); `tests/TestCase.php` (`Http::preventStrayRequests()` in `setUp()`, so no test can reach a real model or tracker); `tests/Feature/Report/SubmitReportTest.php` (`beforeEach(fakePipeline())`: a submit now starts the pipeline, and on the sync queue that ran the real agent).
- Tests: `tests/Feature/Report/{TriageReportJobTest, FileReportJobTest, FileReportActionTest, PipelineTest, LogsTest, ReporterIdentityTest}.php`

### Public APIs for later groups

Namespace prefix `RefactorCircus\Heckler\Domains\Report\`.

- `Support\Pipeline::dispatchTriage(ReportModel)` / `dispatchFiling(ReportModel)` now queue `Jobs\TriageReportJob` / `Jobs\FileReportJob` with `afterCommit()`. `fakePipeline()` still replaces them in tests.
- `Jobs\TriageReportJob(string $reportId)`, `Jobs\FileReportJob(string $reportId)`: public `reportId`, `tries`, `backoff`; `failed(?Throwable)`. `FileReportJob` constants `CAP = 'cap'`, `INFECTED = 'attachment_infected'`, `FILING_OFF = 'filing_off'`, `SCAN_POLL_SECONDS = 60`. Group 9's `heckler:retry` goes through `RetryReportAction` as before.
- `Listeners\StartReportPipeline` on `ReportSubmittedActionEvent` (registered in `ReportServiceProvider::boot()`).
- `Actions\FileReportAction::execute(ReportModel $report, TriageDecision $decision): ReportModel` (internal). Expects the report in `filing`; records with `claim(Filing, Filed, ...)`. Throws `TrackerRateLimitedException`, `PseudonymKeyMissingException` and other tracker errors to the job.
- `Support\IssueBodyBuilder`: `summary(ReportModel, TriageDecision): string`, `issue(ReportModel, TriageDecision, ?string $possiblyRelated = null, list<string> $notes = []): IssueBody`, `comment(ReportModel, TriageDecision): IssueBody`, `facts(ReportModel): array<string, ?string>`; constants `NONE`, `PSEUDONYMOUS`, `IDENTITY`. **Group 9's RedactTrackerCopyJob** can reuse nothing here but should build its notice with `IssueBody` too.
- `Support\Pseudonym::for(string $userType, string $userId): string` (HMAC-SHA256 of `"{type}:{id}"` keyed by `heckler.pseudonym_key`; throws `PseudonymKeyMissingException`).
- Events: `ReportFilingActionEvent(reportId, reference, decision, ?duplicateOf)`, `ReportFiledActionEvent(reportId, reference, TriageOutcome outcome, tracker, issueKey, alreadyFiled)`, `ReportKeptInInboxActionEvent(reference, type)` (a finished event, so Keen audits it after commit). None carries text (AC 25); Group 8's Keen hooks have nothing to redact on them.
- Rows: triage writes `suggested_type` (null when untriaged), `sentiment`, `priority`, `flag` (null for `none`), `summary`, `reasoning`, `decision` (`by: triage`), `triaged_at`; inbox types also `filed_at` (no `tracker`). Filing writes `outcome`, `tracker`, `issue_id|key|url`, `related_key` (new only), `issue_comment_id` (duplicates), `issue_state`, `issue_resolution`, `filed_at`, `synced_at`, and `attachments.tracker_attachment_id`.

### Decisions (decided during build, pending owner review)

1. **FileReportJob's claim keeps the status.** `filing → filing` is no transition, and the report is already `filing` when the job runs (approval, retry or auto triage moved it). The claim is one conditional update, `WHERE status = filing AND attempts = {what the job read}`, that increments `attempts` and touches `updated_at`; 0 rows means another run took it. Consequently "back to the pre-claim status" on a rate limit means the report simply stays `filing` and the job is released; the `filing → awaiting_review` transition of AC 6 is not used by the pipeline.
2. **Scan wait re-dispatches instead of `release()`.** While a scan is pending (and `scan_wait_minutes` from the oldest pending upload has not passed), FileReportJob queues a delayed copy of itself (60 s, or less near the deadline) and ends, so the wait spends none of `pipeline.tries` (3 tries could never cover 30 minutes). After the deadline it files without the pending files and the body says so.
3. **An infected attachment parks the report at `awaiting_review`** with `last_error = attachment_infected` (AC 20 "flags the report"; `flagged` is not reachable from `filing`, and `Flag` is spam/abuse only). It files once a reviewer approves after the scan (`reviewed_at` later than the infected file's `scanned_at`), never forwarding the infected file and noting it in the body.
4. **Deferred because filing is off** records `last_error = filing_off` (in triage and in the filing job), beside AC 19's `cap`.
5. **The gate is asked with no user** in the listener and both jobs (`allows('feedback', null)`, `allows('filing', null)`), as `gateUsing()`'s docblock says for queued jobs. `feedback` off: the listener queues nothing and the triage job does nothing (the report rests at `received`); the filing job defers.
6. **Triage retries put the report back.** A non-rate-limit error before the last try moves `triaging → received` and rethrows (Laravel retries with `backoff`); on the last try the report stays `triaging` so `failed()` moves it to `failed`. `failed()` also fails a report left at `received` by rate-limit releases that used up the tries (`received → triaging → failed`). Untriaged (fail-open or triage off) still sets `triaged_at`.
7. **A missing pseudonym key fails the filing job at once** (`$this->fail()`), as AC 72 says the job records it as `failed`, rather than retrying a config error.
8. **`last_error` is `{ClassBasename}` or `{ClassBasename}:{code}`** (e.g. `TrackerRateLimitedException:429`), never the message. Logs are one `warning` with `{reference, exception: FQCN}`.
9. **NativeIdempotency skips the lookup**: a driver that passes the key to the vendor makes `create()` itself idempotent, so `findByIdempotencyKey()` is only called for the others.
10. **The outbound cap counts reports with a `tracker` and `filed_at` in the last hour** (inbox-only reports don't count), and defers when that count is already `>= max_per_hour`.
11. **Upload failures are reported and swallowed** like link failures: the issue stands and the file stays in the inbox. Body notes: "N attachment(s) in the feedback inbox." (no upload capability), "N attachment(s) not forwarded: their scan did not finish in time. …", "N attachment(s) not forwarded: they did not pass the scan."
12. **Facts and identity**: `include_reporter = none` and `include_organization = false` omit the fact; a missing organization or deleted user renders "—". Identity joins the configured attributes with ", " and is not redacted (it is the host's explicit choice); everything else from the report or model (message, page path, metadata values, host facts, summary, reasoning) is redacted. The pseudonym is the full 64-hex HMAC.
13. **The reporter is read through the morph map** (`Relation::getMorphedModel()` or the class) at filing time; a non-Eloquent reporter counts as gone.
14. **Test infrastructure**: `TestCase::setUp()` calls `Http::preventStrayRequests()` for every Feature test, because wiring the listener made unfaked submits run the real agent on the sync queue.

### Deviations

- `actions/actions-events` (input is a Data object): `FileReportAction::handle(ReportModel $report, TriageDecision $decision)` takes the model and the decision value, as AC 21 specifies.
- `actions/actions-events` ("the starting event carries the input"): `ReportFilingActionEvent` carries ids, the outcome and the duplicate key, not the model or decision text (AC 25).

### Left undone / notes for later groups

- Nothing in the group is left undone. No real network call: tests use `fakeTracker()`, `fakeTriage()` and `HecklerTriageAgent::fake()`, under `Http::preventStrayRequests()`.
- Group 7: `ApplyIssueSnapshotAction` should leave `issue_comment_id`/`outcome` alone; a report filed by FileReportAction already has `issue_state` and `synced_at`.
- Group 8: list/show filters can rely on `last_error` codes `cap`, `filing_off`, `attachment_infected`; the admin resource may show them.
- Group 9: `ForgetReporterAction` reads `outcome`, `issue_key` and `issue_comment_id` as written here.

## Group 7: Two-way sync

Status: done. `composer test` green (PHPStan 0 errors, Pint passed, type coverage 100.0%, Pest 743 passed / 2089 assertions; 36 of them in `tests/Feature/Sync`).

### Files added or changed

- `src/Domains/Sync/SyncServiceProvider.php` (registrar singleton, flow registration, boot-time channel merge, `heckler:sync` command)
- `src/Domains/Sync/Support/ChannelRegistrar.php`
- `src/Domains/Sync/Flows/SyncIssueFlow.php`, `src/Domains/Sync/Flows/Steps/SyncIssueStep.php`
- `src/Domains/Sync/Actions/SyncIssueAction.php`, `src/Domains/Sync/Events/{IssueSyncingActionEvent, IssueSyncedActionEvent}.php`
- `src/Domains/Sync/Console/Commands/SyncCommand.php`
- `src/Domains/Report/Actions/ApplyIssueSnapshotAction.php`
- `src/Domains/Report/Events/{IssueSnapshotApplyingActionEvent, IssueSnapshotAppliedActionEvent, ReportIssueLostActionEvent, ReportPublicStatusChangedActionEvent}.php`
- Outside the group's list: `src/Domains/Report/Actions/ListStaleIssueKeysAction.php` and `src/Domains/Report/Events/{StaleIssueKeysListingActionEvent, StaleIssueKeysListedActionEvent}.php` (the reconcile's query, decision 5); `src/Domains/Tracker/Testing/FakeTracker.php` (`finds()` recording); `tests/Pest.php` (`SyncIssueAction`, `ApplyIssueSnapshotAction`, `ListStaleIssueKeysAction` in `$internal` of `parityGaps()`).
- Tests: `tests/Feature/Sync/{WebhookSyncTest, ChannelRegistrarTest, ReconcileTest}.php`; fixtures `tests/Fixtures/Jira/webhooks/{issue-updated, issue-deleted, project-updated}.json` (signed in the test with `hash_hmac`; `issue-updated` forges a Done status, another project and injected text).

### Public APIs for later groups

- **Webhook endpoint**: Impex's generic inbound route, `POST {impex.routes.prefix}/channels/heckler.{driver}` (route `impex.channels.receive`, `['channel' => 'heckler.jira']`), on `impex.routes.channel_middleware`. Jira's webhook is registered there with the shared secret (README, Group 11).
- `Sync\Support\ChannelRegistrar` (singleton): `register(): void` (merge into `impex.channels`; again after a config change replaces only its own channel), `channels(): array<string, array<string, mixed>>` (what it would register now), static `channelName(string $driver)`, `CHANNEL_PREFIX = 'heckler.'`.
- `Sync\Flows\SyncIssueFlow` (`SLUG = 'heckler-sync-issue'`), `handle(array $payload = []): array{event, issue, synced}`; one step `Sync\Flows\Steps\SyncIssueStep::execute(string $driver, string $issueKey): int`.
- **`Sync\Actions\SyncIssueAction::execute(TrackerTarget $target, string $key): int`** (reports updated). One `find()` on `TrackerManager::driver($target->driver)`, then `ApplyIssueSnapshotAction`. Throws the tracker's exceptions (rate limit included) with no report changed. Events `IssueSyncingActionEvent(tracker, issueKey)`, `IssueSyncedActionEvent(tracker, issueKey, found, ?IssueStateCategory state, reports)`.
- **`Report\Actions\ApplyIssueSnapshotAction::execute(TrackerTarget $target, string $issueKey, ?IssueSnapshot $snapshot): int`**: in one `Tables::db()->transaction()`, every `filed`/`resolved` report with `tracker = $target->driver` and `issue_key = $issueKey` (AC 66). Events `IssueSnapshotApplyingActionEvent(tracker, issueKey, found)`, `IssueSnapshotAppliedActionEvent(tracker, issueKey, ?state, reports, changed)`, plus per report `ReportPublicStatusChangedActionEvent(reference, PublicStatus from, PublicStatus to)` and `ReportIssueLostActionEvent(reportId, reference, tracker, issueKey)`. All finished events, so they wait for commit.
- **Group 9:** `NotifyReporterListener` listens to `ReportPublicStatusChangedActionEvent` and loads the report by `reference`; the event carries no tracker text (AC 69).
- `Report\Actions\ListStaleIssueKeysAction::execute(string $tracker, int $staleAfterMinutes, int $limit): list<string>`.
- `heckler:sync {--issue=}` (`Sync\Console\Commands\SyncCommand`), registered by `SyncServiceProvider` in the console. Exit codes: success; failure on a rate limit (stops), on any unreadable issue (reported, the rest go on), or when the tracker is not configured.
- `FakeTracker::finds(): list<string>` (keys `find()` was asked for).

### Decisions (decided during build, pending owner review)

1. **The report updates live in a Report action.** Sync may not touch `ReportModel` (AC 4), so `SyncIssueAction` reads the issue and hands the snapshot to `Report\Actions\ApplyIssueSnapshotAction`, which owns the transaction and the report events. `SyncIssueAction` keeps the AC 66 signature.
2. **Event names take the suite's `*ActionEvent` suffix**: `IssueSyncingActionEvent`/`IssueSyncedActionEvent` (AC 66's `IssueSyncing`/`IssueSynced…`) and `ReportIssueLostActionEvent` (AC 66's `ReportIssueLost`).
3. **`ReportIssueLostActionEvent` fires once**, when a report's `issue_state` goes from a value to null; later syncs of a still-missing issue only touch `synced_at`. The lost report keeps its status (filed or resolved) and public status (Group 4's resolver rule).
4. **A reopen clears `resolved_at`**; a renamed issue (Jira answers the old key with the new) moves the reports to the snapshot's `issue_key` and `issue_url`, so later webhooks naming the new key still match. `issue_resolution` follows the snapshot (null while open).
5. **The reconcile lists keys through `Report\Actions\ListStaleIssueKeysAction`** (with its own event pair, as every action has), rather than a Report query service Sync could not import anyway. It lists `filed` reports only (AC 67's word), not `resolved`: a resolved issue reopening is caught by its webhook. Keys are ordered by their reports' oldest `COALESCE(synced_at, created_at)`.
6. **The flow runs one step, tried once.** Step arguments are stored by Impex as JSON, so the step takes the driver name and key and builds the `TrackerTarget` itself. A failed read (rate limit, outage) fails the run and is left to the reconcile, which keeps AC 68's "at most one `find()` per delivery". A payload with only an issue id (no key) does nothing, since `find()` takes keys (Group 2 decision 12). The flow parses with the current default driver.
7. **The channel** also sets `direction => inbound` explicitly and no `queue` (Impex's default). An unknown or unconfigurable driver registers no channel instead of failing boot. The flow registers with Tarmac's `afterResolving(FlowRegistry)` + `! has()` pattern while `heckler.impex.enabled` is on; channels need `sync.webhooks.enabled` as well.
8. **Command behaviour**: `reconcile.enabled` off makes `heckler:sync` a no-op, except with `--issue`, which always syncs that key. `stale_after_minutes` accepts 0 (everything is stale); non-numeric or negative values fall back to 360/200.

### Deviations

- `actions/actions-events` (input is a Data object): `SyncIssueAction(TrackerTarget, string)` takes the signature AC 66 gives; `ApplyIssueSnapshotAction(TrackerTarget, string, ?IssueSnapshot)` and `ListStaleIssueKeysAction(string, int, int)` follow it (internal, called by code only). Starting events carry the tracker and key, not the input objects, and no event carries tracker text or report text (AC 25, 69).

### Left undone / notes for later groups

- Nothing in the group is left undone. Every test goes through Impex's real channel endpoint with signed fixtures; the tracker is `fakeTracker(..., 'jira')`; no network call.
- Group 9: notify from `ReportPublicStatusChangedActionEvent`; `heckler:sync` is already registered (AC 89 lists it).
- Group 11: README "sync and reconcile" should name the endpoint above, the shared secret and `previous_secrets` rotation, the hourly schedule (`$schedule->command('heckler:sync')->hourly()`), and that the channel can be overridden by a host channel of the same name.

## Group 8: HTTP API, MCP, Keen

Status: done. `composer test` green (PHPStan 0 errors, Pint passed, type coverage 100.0%, Pest 838 passed / 2460 assertions; 95 of them in the four new test files and HistoryTest).

### Files added or changed

- `src/Domains/Report/routes.php`, `src/Domains/Report/Http/Controllers/ReportController.php`, `src/Domains/Report/Http/Requests/{Index,Store,Show,UpdateReportConsent,Approve,Retry,Dismiss}ReportRequest.php` (consent: `UpdateReportConsentRequest`)
- `src/Domains/Report/Mcp/Requests/{SubmitFeedback,ListFeedbackReports,ShowFeedbackReport,UpdateFeedbackConsent,ApproveFeedbackReport,RetryFeedbackReport,DismissFeedbackReport}McpRequest.php`, `src/Domains/Report/Mcp/Tools/{SubmitFeedback,ListFeedbackReports,ShowFeedbackReport,UpdateFeedbackConsent,ApproveFeedbackReport,RetryFeedbackReport,DismissFeedbackReport}Tool.php`, `src/Domains/Report/Mcp/Tools/Concerns/RegistersForReviewers.php`
- `src/Domains/Report/Resources/ReportResource.php`
- `src/Domains/Attachment/Http/Controllers/AttachmentController.php`, `src/Domains/Attachment/Http/Requests/ShowAttachmentRequest.php`
- `src/Mcp/HecklerServer.php` (`TOOLS` filled; one instructions sentence for reviewers)
- Outside the group's list:
  - `src/Http/Requests/Request.php`, `src/Mcp/Requests/Request.php` (package bases, Tarmac's pattern: `holds()`, `visibleReport()`, a signed-in user required)
  - `src/Domains/Attachment/routes.php` (loaded by `AttachmentServiceProvider`, per http/routes "each domain declares its routes"), `src/Domains/Attachment/Resources/AttachmentResource.php` (beside its model, per http/resources)
  - `src/Domains/Report/Actions/{ListReportsAction, ShowReportAction}.php`, `Data/ListReportsData.php`, `Events/{ReportsListing,ReportsListed,ReportShowing,ReportShown}ActionEvent.php` (read actions, as Tarmac's list/show; their events are `ReadActionEvent`, so Keen skips them)
  - `src/Domains/Report/Exceptions/SubmissionsClosedException.php` (403), `src/Domains/Report/Support/Submissions.php`
  - `src/Domains/Report/Actions/DismissReportAction.php` (static `rules()` for both surfaces' `reason`/`public_note`)
  - `src/Domains/Report/ReportServiceProvider.php` (routes, the `heckler-submit` limiter), `src/Domains/Attachment/AttachmentServiceProvider.php` (routes)
  - `src/HecklerServiceProvider.php` (history rule, Keen hooks, `AUDIT_REDACTED`)
  - `tests/Pest.php` (the five `TODO Group 8` entries removed from `$internal`; new helper `offeredTools()`), `tests/Feature/PackageTest.php` (`TOOLS` now has 7)
- Tests: `tests/Feature/Http/{ReportApiTest, AttachmentApiTest}.php`, `tests/Feature/Mcp/{SubmitFeedbackToolTest, ReportToolsTest}.php`, `tests/Feature/HistoryTest.php`. Parity runs in the existing ArchTest.

### Public APIs for later groups

- Routes (prefix `heckler.routes.prefix`, middleware `heckler.routes.middleware`, off with `heckler.routes.enabled` or `heckler.enabled`): `heckler.reports.index` (GET `reports`), `heckler.reports.store` (POST `reports`, `throttle:heckler-submit`), `heckler.reports.show` (GET `reports/{report}`), `heckler.reports.consent` (PATCH `reports/{report}/consent`), `heckler.reports.approve|retry|dismiss` (POST, approve and retry answer 202), `heckler.attachments.show` (GET `reports/{report}/attachments/{attachment}`). `{report}` is the reference, `{attachment}` the attachment id (scoped to the report). Controllers carry `@response` docblocks for Group 10's OpenAPI.
- MCP tools in `HecklerServer::TOOLS`: `submit-feedback-tool`, `list-feedback-reports-tool`, `show-feedback-report-tool`, `update-feedback-consent-tool`, `approve-feedback-report-tool`, `retry-feedback-report-tool`, `dismiss-feedback-report-tool`. Each takes `report` (the reference) where a route has `{report}`. Admin tools (approve, retry, dismiss) use `RegistersForReviewers` (`manage` or `view-any`, or authorization off).
- `ReportResource`: `(new ReportResource($report))->withInternals(bool)`; `schema()` declares every field (the sender's required, the inbox's optional). Sender fields: `reference, type, message, page, public_status, public_note, submitted_at, contact_consent, attachments`. Internals add `status, suggested_type, sentiment, priority, flag, summary, reasoning, decision, redactions, surface, server, metadata, attempts, last_error, outcome, tracker, issue_key, issue_url, related_key, issue_state, issue_resolution, reporter{type,id}, organization, reviewed_by, reviewed_at, triaged_at, filed_at, resolved_at, synced_at, age_hours, overdue`. Never `id`, `idempotency_key`, `message_hash`, `user_agent`. **Group 9's export** should use the sender set (`(new ReportResource($r->load('attachments')))->resolve()`).
- `AttachmentResource`: `id, name, mime, size, scan_status` (never path, disk, sha256).
- `ListReportsAction::execute(ListReportsData, ?Authenticatable $owner)` (null = every report) → `CursorPaginator`; `ListReportsData` (`all`, filters, `sort` in `SORTS`, `per_page`, `cursor`; `needsViewAny(array $input)`; `INTERNAL_FILTERS`; `pagination()` cursor default 25). `ShowReportAction::execute(ReportModel)`.
- `Report\Support\Submissions::open(?Authenticatable): bool` (feedback + submit switches + `submissions.enabled`). `Report\Exceptions\SubmissionsClosedException::make()` (403, "Sending feedback is turned off right now.").
- `ReportServiceProvider::SUBMIT_LIMITER = 'heckler-submit'`, `ReportServiceProvider::submitLimit(mixed): array{int max, int minutes}`.
- `SubmitFeedbackMcpRequest::serverName(): string`.
- `DismissReportAction::rules()`.
- `HecklerServiceProvider::AUDIT_REDACTED` (`message, metadata, page, user_agent, public_note`).
- Tests: `offeredTools(): list<string>` in `tests/Pest.php` (tool names a fresh `HecklerServer` context offers the signed-in user).

### Decisions (decided during build, pending owner review)

1. **The status field is `public_status`.** AC 26 says the store answer has "`status` as `public_status`". Every caller gets the public status under `public_status`; `view-any` also gets the internal one under `status`. So the field name always says which status it is, and the `status`/`public_status` filters match the fields.
2. **One `ReportResource` with two field sets, picked by the request** (`withInternals()`), rather than two resources. The resource reads nothing from the request (http/resources), but its payload depends on what the caller passes. Internal fields are optional in `schema()`.
3. **Who gets the internals:** whoever passes `viewAny` on the report policy (every signed-in user while authorization is off). Approve, retry and dismiss always answer with the internals, because only `manage` holders reach them.
4. **Strangers get 404 on every report route.** Requests resolve the report by reference and refuse with `ModelNotFoundException` unless `view` passes (MCP: "Not found."). Then the operation's own ability decides 403. Owner on approve, retry or dismiss gets 403; a `view-any` holder on consent gets 403.
5. **Consent is owner-only even with authorization off.** Both consent requests check `isOwnedBy()` as well as the policy, so a non-owner gets 403, not the action's 422.
6. **Internal filters need `view-any`:** `all=1` and any of `status, flag, sentiment, priority, tracker, issue_key, older_than_hours, overdue` are refused (403 or "Unauthorized.") without it, so the inbox's fields cannot be probed through a filter. `public_status` and `type` filter a caller's own list. `sort`: `-submitted_at` (default, newest first), `submitted_at`, `age` (youngest first), `-age` (oldest first); the id breaks ties for the cursor.
7. **Read actions added** (`ListReportsAction`, `ShowReportAction`) with `ReadActionEvent` events, so both surfaces go through one action, as Tarmac does. The attachment download has **no action**: it is a read that streams one file and has no MCP mirror (AC 34). Its request reads the row and streams the disk itself.
8. **Attachments are addressed by their ULID under the report's reference.** They have no other identifier. The id is checked against the report, so a file of another report answers 404. Owner refusals (pending, unscanned, error, infected) are 403, from `AttachmentPolicy::view`.
9. **Route models resolve in the request, not by implicit binding.** Requests look the report up by reference and the attachment by id under it (`visibleReport()`, `attachment()`), as Tarmac's `documentNamed()` does. Under Testbench's `api` group the binding was not applied, so the request does not rely on it. The routes keep `{report:reference}`.
10. **The edge limiter keys a user by the SHA-256 of their morph** (`user:{hash}`, else `ip:{ip}`) and reads `routes.submit_limiter` per request. A malformed value falls back to 10 a minute.
11. **"Feedback is off" is an exception, not a false `authorize()`:** `SubmissionsClosedException` (a `HecklerException`, 403) carries the message on both surfaces. The submit tool is also not registered then. A client that calls it anyway gets the server's tool error.
12. **The serving server's name** is `heckler.cortex.server` while Cortex runs the tool (surface `cortex`), else the `#[Name]` of `HecklerServer` (`Heckler`), else its class basename. laravel/mcp exposes no server name to a tool request.
13. **No act-as.** Keystone has no actor-override mechanism. The submit and consent requests always use `$this->user()`, never `actor()`, and declare no reporter argument. Undeclared arguments (`user_id`, `act_as`, `server`) are dropped by validation, as the tests show.
14. **Keen subject hook.** Heckler's events carry ids, not models, so a Keen `subject()` hook (only for events in Heckler's namespace) loads the report by `reportId`, else `reference`. Entries are therefore subjects of the report, labelled by reference, with snapshots and diffs of it. The per-report history rule (`view` on the report) applies to them.
15. **Attachment names are kept out of Keen by construction, not by `redact('name')`.** Keen's redaction is by field name across every package, so redacting `name` would blank every package's `name` diffs. Attachments are never a subject: their events resolve to the report. They are labelled by id rather than Keen's default `name` attribute. The five report text fields are redacted with `redact()`.
16. **The admin tools register for `manage` or `view-any`** (AC 36's wording), though approve, retry and dismiss need `manage`. A `view-any`-only holder sees them and gets "Unauthorized." from the policy.

### Deviations

- `http/request-persist` ("`persist()` calls one action"): `ShowAttachmentRequest::persist()` streams the file without an action (decision 7).
- `http/resources` ("no conditionals on request context; the same model always yields the same payload"): `ReportResource` has two field sets, chosen by the caller through `withInternals()` (decision 2). AC 28 requires them.
- `actions/actions-events` (input is a Data object): `DismissReportAction` still takes its two strings (Group 4's deviation). Its rules are now a static `rules()` on the action, so both surfaces validate the same input.

### Left undone / notes for later groups

- Nothing in the group is left undone.
- Group 9: the unsubscribe route goes outside the auth group (`routes.unsubscribe_middleware`). Load it from the Report provider with its own group, and check `heckler.enabled` as `ReportServiceProvider::boot()` does. Export can reuse `ReportResource` (the sender's set) and `AttachmentResource`.
- Group 10: OpenAPI reads the `@response` docblocks on `ReportController` and `AttachmentController`. Parity of routes and tools: every report route has a tool except `heckler.attachments.show` (no MCP attachments in v1, AC 34).

## Group 9: Notifications, privacy commands, console

Status: done. `composer test` green (PHPStan 0 errors, Pint passed, type coverage 100.0%, Pest 888 passed / 2621 assertions; 50 of them in the seven new test files).

### Files added or changed

- `src/Domains/Report/Listeners/NotifyReporterListener.php`, `src/Domains/Report/Notifications/ReportStatusChangedNotification.php`
- `resources/views/notifications/report-status-changed.blade.php` (markdown mail), `resources/views/unsubscribe.blade.php` (the GET confirmation page); namespace `heckler`, published by the existing `heckler-views` tag
- `src/Domains/Report/Http/Controllers/UnsubscribeController.php`, `src/Domains/Report/Http/Requests/UnsubscribeReportRequest.php`
- `src/Domains/Report/Actions/{ExportReporterAction, ForgetReporterAction}.php`, `src/Domains/Report/Data/ReporterData.php`, `src/Domains/Report/Events/{ReporterExporting, ReporterExported, ReporterForgetting, ReporterForgotten}ActionEvent.php`
- `src/Domains/Report/Jobs/RedactTrackerCopyJob.php`
- `src/Domains/Report/Console/Commands/{PruneCommand, RetryCommand, ExportCommand, ForgetCommand}.php`, `Console/Commands/Concerns/ResolvesReporter.php`
- Outside the group's list:
  - `src/Domains/Report/ReportServiceProvider.php`: the listener on both events, `loadViewsFrom(resources/views, 'heckler')`, the unsubscribe route, the four commands
  - `database/migrations/2026_12_18_000000_create_heckler_tables.php`: `notified_statuses` json nullable on reports (decision 1)
  - `src/Domains/Report/Models/ReportModel.php`: `notified_statuses` cast and docblock; new `findReporter(): ?Authenticatable` (the morph-map lookup Group 6 had privately in `IssueBodyBuilder`, which now calls it)
  - `src/Domains/Report/Support/IssueBodyBuilder.php` (uses `findReporter()`; private `reporter()` removed)
  - `src/Domains/Tracker/Contracts/RedactsContent.php`: `@throws TrackerRateLimitedException` on both methods (docblock only; PHPStan flagged the job's catch as dead without it)
  - `tests/Pest.php`: `ExportReporterAction` and `ForgetReporterAction` in `$internal` of `parityGaps()`
- Tests: `tests/Feature/Notifications/{NotifyReporterTest, UnsubscribeTest}.php`, `tests/Feature/Privacy/{ExportReporterTest, ForgetReporterTest}.php`, `tests/Feature/Console/{PruneCommandTest, RetryCommandTest, PrivacyCommandsTest}.php`. Notification tests use `Workbench\App\Models\User` (it has `Notifiable`; the `user()` helper's base User does not, which the "cannot be notified" case uses).

### Public APIs for later groups

- Route `heckler.reports.unsubscribe`: `GET|POST {routes.prefix}/reports/{report:reference}/unsubscribe` (one `Route::match`, so the name is unique), middleware `heckler.routes.unsubscribe_middleware` + `signed`, outside the auth group, loaded only while `heckler.enabled` and `routes.enabled`. GET: the HTML confirmation (`heckler::unsubscribe`) or, for JSON, `{data: {reference, contact_consent}}`. POST: withdraws through `UpdateContactConsentAction` as the report's sender, same answers. A bad signature is 403, a gone report 404. **Group 10:** the OpenAPI document will see this route; it has no MCP tool by design (a mail link), and its action (`UpdateContactConsentAction`) already has both surfaces.
- `Notifications\ReportStatusChangedNotification(ReportModel $report, PublicStatus $status)` (queued, `deleteWhenMissingModels`): `via()` = `notifications.channels`; `toMail()` (markdown `heckler::notifications.report-status-changed`, `List-Unsubscribe: <signed url>`, `List-Unsubscribe-Post: List-Unsubscribe=One-Click`); `toArray()`/`content()` = `{reference, type, type_label, excerpt, status, status_label, public_note, url}`; `unsubscribeUrl(): ?string` (null while the routes are off); constants `EXCERPT_LENGTH = 140`, `UNSUBSCRIBE_ROUTE`, `VIEW`; static `statusLabel(PublicStatus)`.
- `Listeners\NotifyReporterListener` on `ReportPublicStatusChangedActionEvent` and `ReportDismissedActionEvent` (only with `hasPublicNote`).
- `ReportModel::findReporter(): ?Authenticatable`; `notified_statuses` (`list<string>|null`).
- `Data\ReporterData(string $userType, string $userId)` (rules `user_type`, `user_id`: required strings ≤191).
- `Actions\ExportReporterAction::execute(ReporterData): array{reporter: {type, id}, exported_at, reports: list<ReportResource sender fields incl. attachments>}`. Events `ReporterExportingActionEvent(userType, userId)`, `ReporterExportedActionEvent(userType, userId, reports, attachments)`.
- `Actions\ForgetReporterAction::execute(ReporterData): array{reports: int, attachments: int, redaction_queued: list<string>, left_for_host: list<string>}`. Events `ReporterForgettingActionEvent(userType, userId)`, `ReporterForgottenActionEvent(userType, userId, reports, attachments, redactionQueued, leftForHost)`.
- `Jobs\RedactTrackerCopyJob(string $tracker, string $issueKey, ?string $commentId = null)`, `NOTICE` (the erasure text), on the pipeline queue settings.
- Commands: `heckler:prune {--chunk=1000}`, `heckler:retry {reference?} {--deferred} {--failed} {--stale}` (exit 2 with neither; 1 when any report is refused or the reference is unknown), `heckler:export {id} {--type=}` (pretty JSON on stdout), `heckler:forget {id} {--type=}` (counts, queued keys, keys left for the host). `heckler:sync` stays in Sync. **Group 11:** README should name all five and say to schedule `heckler:prune` daily and `heckler:sync` hourly.

### Decisions (decided during build, pending owner review)

1. **"Once per status" is a `notified_statuses` json column** on reports (added to the single migration), claimed in one `Tables::db()` transaction with `lockForUpdate()` that also re-reads consent. Laravel's `notifications` table was not used: it exists only when the host uses the `database` channel and keys by notifiable, not by report. A status that was claimed stays claimed: a reopen (`completed → in_progress → completed`) is not news twice. The claim is a raw column write from the listener (no action, no events), since it is bookkeeping of a notification, not a report change.
2. **Order of the checks**: `heckler.enabled`, `notifications.enabled`, consent, status in `notifications.on`, not yet notified → claim → host `notifyUsing()` (true skips ours; the claim stands, so the host is called once per status too) → the reporter resolves through the morph map and uses `Notifiable` → notify. A reporter who is gone or not `Notifiable` uses up the claim and gets nothing.
3. **The notification's `to` is the event's**, not re-read from the row; the dismissal path notifies only with a public note (AC 77), with `to = closed`.
4. **The excerpt** is the stored message (redacted when `redaction.at_rest` is on), whitespace squished, cut to 140 characters by `Str::limit` (adds `...`). The type is shown by its `heckler.types.{type}.label`.
5. **The unsubscribe link is one `Route::match(['GET','POST'])`** behind `signed` (not `signed:relative`) and never expires: RFC 8058 senders expect a link that keeps working. POST withdraws through `UpdateContactConsentAction` with the reporter resolved from the morph as the "user", so the action's owner guard and events apply. A reporter who is gone cannot be resolved, so the POST changes nothing (they cannot be notified anyway). Already withdrawn: no action call, no event, same answer.
6. **Export and forget take a `ReporterData` (morph)**, not an Authenticatable, so an account the host already deleted can still be exported or erased. The export's events are audited `ActionEvent`s (not `ReadActionEvent`), so an access request leaves a Keen entry (morph and counts only, AC 73).
7. **Forget's redaction rule**: filing allowed means `filing.enabled` and the `feedback` and `filing` switches (asked with no user) and a non-`null` driver; the report's own `tracker` name is resolved through `TrackerManager::driver()`, and an unknown driver counts as "no capability". Rows go by mass delete (as pruning does), attachments through `AttachmentModel::purge()`, jobs dispatched `afterCommit()` inside the transaction. Keys in the result and event are unique per list.
8. **`RedactTrackerCopyJob` carries the tracker name, issue key and comment id** (the report no longer exists, so "jobs carry the report id only" cannot apply); no text, no reporter. It does nothing if the driver no longer supports `RedactsContent`, releases on a rate limit, and after its last try logs the key and exception class only.
9. **`heckler:prune` calls `model:prune`** for `ReportModel` then `AttachmentModel` (both `MassPrunable`, so their overridden `pruneAll()` runs). `heckler:retry --stale` selects `triaging`/`filing` reports whose `updated_at` is older than `pipeline.stale_after_minutes`; the action re-checks each.

### Deviations

- `actions/actions-events` ("read actions have no events"): `ExportReporterAction` is a read but dispatches an audited event pair, because the ArchTest demands a pair for every action and an access request should be on record (decision 6).
- AC 25 ("jobs carry the report id only"): `RedactTrackerCopyJob` carries tracker, key and comment id, as the report is deleted before it runs (decision 8).

### Left undone / notes for later groups

- Nothing in the group is left undone. No network call: the tracker is `fakeTracker()`, mail goes to the `array` transport.
- Group 10: see the unsubscribe route note above. Group 11: README privacy section should say other people's comments, issue history and the vendor's backups are out of reach (AC 73), and document `notified_statuses` once-per-status behaviour and the List-Unsubscribe headers.

## Group 10: OpenAPI, TypeScript client, Atrium module

Status: done. `composer test` green (PHPStan 0 errors, Pint passed, type coverage 100.0%, Pest 935 passed / 2883 assertions; 10 of them in OpenApiTest and AtriumModuleTest). In `atrium/`: `pnpm typecheck` clean, `pnpm test` 5 files / 46 tests passed, `pnpm build` writes `dist/atrium/` (deterministic: a second build is byte-identical). `composer client:generate` runs end to end and reproduces the committed `openapi.json`, `client/src/schema.d.ts`, `client/dist` and `client/openapi.sha256` byte for byte. The atrium gates also pass with `client/node_modules` absent, as in the `ui` CI job.

### Files added or changed

- `openapi.json` (Scramble export: 10 operations, the nine Heckler routes and Keen's `/history`; server `http://localhost/api/heckler`)
- `client/` (`@refactor-circus/heckler-client`): `package.json`, `package-lock.json`, `tsconfig.json`, `src/index.ts`, generated `src/schema.d.ts`, built `dist/index.{js,d.ts}` (committed, as Tarmac does), `openapi.sha256`
- `bin/client-stamp.php` (Tarmac's), and `composer.json`'s `client:generate` gains its last step `@php bin/client-stamp.php` (scripts only, no dependency change)
- `workbench/app/Providers/WorkbenchServiceProvider.php`: Tarmac's Scramble configuration (fixed host, prefix as `api_path`, no cache, title/version/description) and the transformer that replaces `ReportResource` and `AttachmentResource` component schemas with their own `schema()`
- `atrium/`: `package.json` (Tarmac's dev dependencies, same SDK pin `github:refactor-circus/atrium#015c12fd…&path:ui/sdk`, plus `axe-core` 4.14.1), `pnpm-lock.yaml`, `pnpm-workspace.yaml`, `tsconfig.json` (with the `openapi-fetch` path of MODULES.md §6, since sources import types from `client/src/index.ts`), `vite.config.ts`, generated `auto-imports.d.ts`, `components.d.ts`
  - `src/atrium.ts`, `src/atrium.css`, `src/env.d.ts`, `src/routes.ts`, `src/integration.json`, `src/locales/heckler.en.json`
  - `src/components/api.ts` (types from the client, `HecklerOptions`, `hecklerOptions()`, status lists, `fieldErrors()`/`firstError()`/`messageOf()`/`statusOf()`), `src/components/HecklerSend.vue` (the widget), `src/components/HecklerLive.vue` (the polite live region)
  - `src/pages/reports/index.vue` (Feedback: inbox or My reports), `src/pages/reports/[report].vue` (one report)
  - `test/setup.ts`, `test/heckler.ts` (fixtures, `screenFor()`, `mockHeckler()`), `test/a11y.ts` (`axeViolations()`, `tabbables()`, `press()`, `type()`), `test/integration.test.ts`, `test/nuxt-ui-guard.test.ts`, `test/widget.test.ts`, `test/pages.test.ts`, `test/accessibility.test.ts`
- `dist/atrium/` (`atrium.js`, `atrium.css`, `chunks/`, `build.json`, `integration.json`), committed
- `tests/Feature/OpenApiTest.php`, `tests/Feature/AtriumModuleTest.php`
- `.gitattributes`: `/atrium export-ignore` (MODULES.md step 7; `dist/` and `client/` ship)
- `.github/workflows/tests.yml`: unchanged. The scaffold already holds Tarmac's `client` and `ui` jobs, which this group's files now satisfy.

### Public APIs for later groups

- Client: `createHecklerClient(options: ClientOptions & { baseUrl })` → `HecklerClient` (`Client<paths>`); types `Report`, `Attachment`, `PublicStatus`, `ReportStatus`, `SendFeedback`, `ApproveReport`, `DismissReport`, `paths`, `components`; const `PUBLIC_STATUSES`. `baseUrl` is the host's `heckler.routes.prefix` URL.
- Atrium: module key `heckler`; nav item "Feedback" → `/heckler/reports`; screens `heckler.reports` (list, `/heckler/reports`) and `heckler.report` (detail, `/heckler/reports/:report`); widget `heckler.send`. The `heckler.reports` screen's options: `types` (`$config atrium.integrations.heckler.types`, string-map, default the five shipped types), `default_type`, `message_min_length`, `message_max_length` (from `heckler.submissions.*`), `attachments` (`heckler.attachments.enabled`, default false), `max_files`.
- Regenerate after any route, request or resource change: `composer client:generate`, then `pnpm build` in `atrium/` (the client's `src` is a build input), and commit `openapi.json`, `client/`, `dist/atrium/`.

### Decisions (decided during build, pending owner review)

1. **The widget reads its options from the `heckler.reports` screen.** Atrium's widget declarations carry no options, so the widget asks `atrium.screens.show` for `heckler.reports` (as the pages do) and reads `options` there. Without them it falls back to the shipped defaults.
2. **Type labels come from `atrium.integrations.heckler.types`, defaulting to the five shipped types.** `$config` casts cannot read `heckler.types` (a map of arrays). A host that adds or renames a type in `heckler.types` must list it there too (`['bug' => 'Bug', ...]`), else the widget offers the defaults and the API refuses an unknown one with a 422 beside the field. Group 11 / README: worth one line.
3. **Inbox or My reports is decided by the API, not by a permission list.** Atrium gives modules no abilities. The page asks `GET /reports?all=1`; a 403 means no `view-any`, and it lists the caller's own reports. Booleans go as `1` (`all=1`, `overdue=1`): Laravel's `boolean` rule refuses `true`.
4. **`manage` cannot be known client-side, so review controls show to every `view-any` holder.** Approve, retry and dismiss (and the bulk ones) are enabled by status (`APPROVABLE`, `RETRYABLE`, `DISMISSABLE`, mirroring `ReportStatus`); a 403 is said in text ("You may not review reports."). A future `meta.abilities` on the show/index answer would let the module hide them.
5. **Bulk approve and dismiss loop over the selection**, one request per report (there is no bulk endpoint), and report what was done and which references were refused and why. Bulk dismiss opens a dialog for the reason and the public note, applied to each.
6. **The public note is set through approve or dismiss** (their `public_note`), the only API that writes it.
7. **The module reaches the API through `useAtriumIntegration('heckler')`, typed by the client's generated `paths`, and imports its types from `client/src/index.ts` (type-only)**, as Tarmac does. It does not call `createHecklerClient` at run time: that entry's `openapi-fetch` import would resolve from `client/`, which the `ui` job does not install, and the client it builds is the same `openapi-fetch` client Atrium's factory makes.
8. **`page` is the current route's path, without the query string**, which could hold private values.
9. **The unsubscribe route (`Route::match(['GET','POST'])`) is documented once, by GET**: Scramble documents a route by its first method. OpenApiTest checks the documented method is one of the route's.
10. **The type picker is a radio group** (five visible options, arrow keys move and pick), not a select. Its `UFormField` has no `name`: with one, Reka adds a hidden unlabelled `<input>` that axe flags (`label`).

### Deviations

- None from the listed standards. (The module's code is outside the PHP standards; it follows Atrium's MODULES.md and Tarmac.)

### Accessibility (AC 87): what is tested and what is checked by hand

- Tested (vitest + axe-core 4.14.1, `runOnly` tags `wcag2a, wcag2aa, wcag21a, wcag21aa, wcag22aa`, zero violations): the widget blank (screenshots on), with client and server errors, and after sending; the inbox; My reports; a report as its sender sees it; a report as a reviewer sees it and its open approve dialog. Also: labels by `for`/legend, errors beside fields via `aria-invalid` + `aria-describedby`, a `role="status"` `aria-live="polite"` region on all three, statuses and "Overdue" as text, a keyboard-only send (Tab order, arrow key picks a type, Space ticks consent, Enter sends), and a dialog that takes focus, closes on Esc and returns focus to its trigger. happy-dom performs no default key actions, so `test/a11y.ts`'s `press()` performs the browser's (button activation, implicit submit) unless a handler prevented it.
- Checked only by hand (axe in happy-dom has no layout, so these rules are incomplete or not run): contrast 1.4.3 and 1.4.11 (Nuxt UI under Atrium's theme); target size 2.5.8 (checkboxes and radios are set to `size-6`, links `min-h-6`, buttons are Nuxt UI `md`, 32px); reflow at 320 CSS px 1.4.10; text spacing 1.4.12; focus visible 2.4.7 (Nuxt UI's `focus-visible` outlines) and focus not obscured 2.4.11; consistent help 3.2.6 (the host places the widget). No manual pass has been made in a browser yet.

### Left undone / notes

- Nothing in the group is left undone. No network call: the module's tests mock Atrium's and Heckler's APIs. Vitest prints a few `DOMException [AbortError]` lines at teardown (happy-dom aborting a pending request when the window closes); they fail nothing.
- Scramble infers `StoreReportRequest.metadata` as an array of strings (it is a string map); the generated type is loose there. The module does not send metadata.
- Group 11 / README: the client is `@refactor-circus/heckler-client` with `createHecklerClient({ baseUrl })`, the widget key is `heckler.send`, the screens are as above (already as Group 11 assumed).

## Group 11: Docs

Status: done (11.1, 11.2). 11.3, the full `composer test` gate, is left to the coordinator, because Group 10 ran Testbench in the same worktree at the same time. Run here: `vendor/bin/pest tests/Unit/DocsTest.php` (37 passed / 184 assertions), `vendor/bin/pest tests/Unit` (106 passed / 328 assertions), `vendor/bin/pint tests/Unit/DocsTest.php` (passed). PHPStan does not cover `tests/`; DocsTest is fully typed for type coverage.

### Files added or changed

- `README.md`: rewritten. Sections: Installation (Keen/Impex/Cortex/Heckler migrations, Passport `auth:api`, queue, schedule), Local-only mode, Types (incl. `ReportKeptInInboxActionEvent`, Q-6), The pipeline and review mode, Jira (OAuth vs basic, gateway, scoping, idempotency label, admin webhook with shared secret only (Q-8), the Impex endpoint `POST {impex prefix}/channels/heckler.jira`, secret rotation), Sync and reconcile, Kill switches (`gateUsing` + a host-side PennantPlus example), Host hooks, How triage is kept safe (OWASP LLM Top 10 2025 table), Privacy (stored, what leaves to whom, pseudonym key (Q-10), redaction and its limits, consent, retention, export, erasure incl. tracker redaction (Q-7) and what is out of reach, processors), Attachments and scanning, Notifications (once per status via `notified_statuses`, RFC 8058 headers), Accessibility (WCAG 2.2 AA; widget + nav, no shell action (Q-5)), HTTP API, MCP (7 tools), Atrium, Permissions (4 abilities), Console commands (5), Testing your app, Writing a tracker driver (contract, capabilities incl. `RedactsContent`, write guard, renderer rules, Linear/GitHub table from AC 52), Configuration (every top-level key), Not built yet (D-11), What is not verified.
- `CHANGELOG.md`: an `[Unreleased]` entry (to be tagged v0.1.0) with `### Added`; the scaffold's placeholder `v0.1.0 - 202x-xx-xx` section removed, since nothing was released.
- `resources/boost/skills/heckler-development/SKILL.md`: rewritten for host integration, frontmatter as Tarmac's.
- `tests/Unit/DocsTest.php` (new).

### Public APIs for later groups

None. DocsTest reads the code, so a later change must keep the README in step: top-level keys of `config/heckler.php` (in `## Configuration`, backticked), tool names from `HecklerServer::TOOLS` (`#[Name]`, else `$name`, else kebab basename; also pinned to the 7 names), `HecklerAbilities::ABILITIES` keys (in `## Permissions`), the public `*Using`/`extend*`/`fake*` methods of `Heckler` (as `Heckler::{hook}(`, pinned to the 10 hooks), the `heckler:*` signatures of `src/Domains/*/Console/Commands/*.php` (pinned to the 5), the AC 90 section headings, and the CHANGELOG / skill basics.

### Decisions (decided during build, pending owner review)

1. **DocsTest lives in `tests/Unit`**, not `tests/Feature` as tasks.md lists, so it runs framework-free (no Testbench): it `require`s the config file, reflects on classes and reads files.
2. **"Every hook" means the public `*Using()`, `extend*()` and `fake*()` methods of `Heckler`** (AC 88's list), not the getters (`allows`, `facts`, `reportUrl`, ...).
3. **The README documents the Atrium module from AC 86/87 and Group 10's brief**, written while Group 10 was building it. Its build command line (`pnpm install && pnpm typecheck && pnpm test && pnpm build`) follows Tarmac's; check it against Group 10's `atrium/package.json` at the gate.
4. **Jira permissions named in the README** (browse, create issues, add comments, link issues, create attachments, edit issues and own comments) are what the driver's calls need, from Atlassian's docs; not checked against a live project.

### Deviations

None.

### Left undone / notes

- 11.3 (full gate) for the coordinator.
- If Group 10 changes the client package name, `createHecklerClient`, the widget key `heckler.send` or the module's screens, update the README's HTTP API and Atrium sections and the CHANGELOG line.
