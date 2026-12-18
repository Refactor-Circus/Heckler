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
