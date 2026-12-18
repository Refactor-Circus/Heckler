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
