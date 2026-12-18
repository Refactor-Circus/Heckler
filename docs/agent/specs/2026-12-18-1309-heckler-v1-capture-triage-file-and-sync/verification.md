# Verification: Heckler v1: capture, triage, file and sync product feedback

Date: 2026-12-18 · Result: PASS

Test paths are relative to the package root. "pass (deviation: …)" marks a criterion the build meets in a form decisions.md or build.md records as a departure from the spec's wording. "pass (partial: …)" marks a criterion whose v1 scope is proven but where some part rests on a code reference, a later driver or a manual check, as noted.

## Gates

| Check | Result | Detail |
| --- | --- | --- |
| Tasks | pass | tasks.md: 33 of 33 boxes ticked, none open |
| Full gate (`composer test`) | pass | exit 0. PHPStan passed, 0 errors; Pint passed; type coverage 100.0 %; Pest 935 tests passed, 2883 assertions |
| Standards drift (`vendor/bin/ringside check`) | pass | exit 0, "ringside: check passed." |
| Atrium typecheck (`pnpm typecheck`, vue-tsc) | pass | exit 0, no errors |
| Atrium tests (`pnpm test`, vitest) | pass | exit 0. 5 files, 46 tests passed. happy-dom prints `AbortError` stack traces at window teardown (9); they are teardown noise and fail nothing |

## Acceptance criteria

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: Composer requirements | pass | tests/Feature/ComposerTest.php "requires what it stands on and nothing else", "never names the packages it must not stand on", "only suggests ext-gd…"; tests/ArchTest.php "it requires exactly the packages it stands on", "no code asks whether a class exists…" |
| Criterion 2: Package class | pass | tests/Feature/PackageTest.php "registers with keystone as heckler, with its mcp server", "publishes its config, migrations and views under their tags", "declares its abilities…"; tests/Feature/HistoryTest.php (Keen rule, audit hooks) |
| Criterion 3: Five domains | pass | tests/Feature/PackageTest.php "registers exactly its five domain providers" |
| Criterion 4: Domain boundaries | pass | tests/ArchTest.php "the tracker domain imports nothing…", "the triage domain depends on the tracker contract and values only", "the sync domain calls the report domain only through its actions", "the attachment domain imports nothing from triage, tracker or sync" |
| Criterion 5: Report model | pass (deviation: build adds `message_hash`, `decision`, `notified_statuses`) | tests/Feature/Report/ReportModelTest.php "lives in the configured table", "has the columns of criterion 5 and never an IP address", "casts its enums…", "policy › is registered from heckler.policies". Indexes by code reference: database/migrations/2026_12_18_000000_create_heckler_tables.php lines 98–103 |
| Criterion 6: Pipeline status | pass | tests/Feature/Report/StatusTest.php "allows exactly the moves of the transition table", "makes dismissed the only terminal status", "refuses a status change the table does not allow" |
| Criterion 7: Public status | pass | tests/Feature/Report/StatusTest.php "derives the public status from the status and the issue state", "maps issue states through heckler.public_status.map…", "derives the public status on every save…" |
| Criterion 8: Attachment model | pass | tests/Feature/Attachment/AttachmentModelTest.php "lives in the configured table with its columns cast"; StoreAttachmentsTest.php "sanitises the name…", "shortens a long name to 120 characters…" |
| Criterion 9: Migrations | pass | one migration (2026_12_18_000000_create_heckler_tables.php); tests/ArchTest.php "tables are named through Tables, never as literals", "nothing reaches the default connection instead of Tables::db()" |
| Criterion 10: Pruning | pass | tests/Feature/Report/PruneTest.php (all four); AttachmentModelTest.php "prunes attachments and their files after attachment_days", "keeps… null", "…0" |
| Criterion 11: Factories | pass | ReportModelTest.php "builds each state of the factory", "marks flagged, duplicate and consented reports"; AttachmentModelTest.php "has clean and infected factory states" |
| Criterion 12: Types | pass | SubmitReportTest.php "input rules › follows the configured message lengths and types"; TriageReportJobTest.php "routing › keeps a type that does not file in the inbox, with no tracker call, and tells the host" |
| Criterion 12a: Inbox-only hook | pass | TriageReportJobTest.php "routing › keeps a type that does not file in the inbox… and tells the host" (fakes `ReportKeptInInboxActionEvent`) |
| Criterion 13: Submitting | pass | SubmitReportTest.php "stores a received report with a reference and an idempotency key", "announces the report with its id and reference only", "input rules › refuses what criterion 13 refuses", "rejects attachments while they are off, not ignores them", "attachments › …" |
| Criterion 14: Abuse guards | pass | SubmitReportTest.php "abuse guards › …" (per-user, decay, per-organization, refused not counted, repeat, repeat window, links) |
| Criterion 15: Edge limiter | pass | tests/Feature/Http/ReportApiTest.php "limits submits at the edge with 429 and Retry-After, per user" |
| Criterion 16: Dispatching the pipeline | pass | tests/Feature/Report/PipelineTest.php "starting › …" (six cases) |
| Criterion 17: TriageReportJob | pass | tests/Feature/Report/TriageReportJobTest.php (claim, routing ×6, rate-limit release, retry, fail open, failure logging, pipeline queue, type never overwritten) |
| Criterion 18: Approving | pass | tests/Feature/Report/ApproveReportTest.php (all eight); FileReportJobTest.php "review mode › refuses a reviewer's…" |
| Criterion 19: FileReportJob | pass (deviation: a rate limit leaves the report in `filing` rather than the pre-claim status; build decision "Filing claim") | FileReportJobTest.php "claims the report…", "defers, and never fails into failed_jobs…", "loses the claim…", "defers with last_error cap…", "leaves the report filing and releases the job on a rate limit", "fails the report after its last try…" |
| Criterion 20: Attachments wait for their scan | pass (deviation: waits by re-queueing a delayed copy, not `release()`; an infected file parks at `awaiting_review`, not `flagged`; build decisions "Scan wait", "Filing claim") | FileReportJobTest.php "attachments › …" (five cases) |
| Criterion 21: Filing | pass | tests/Feature/Report/FileReportActionTest.php (already filed, verified duplicate, unverified duplicate, link, swallowed link failure, "Possibly related", attachments ×3, body) |
| Criterion 22: Dismissing | pass | tests/Feature/Report/DismissReportTest.php (all six); NotifyReporterTest.php "notifies when a dismissal carries a public note, and not otherwise" |
| Criterion 23: Retrying | pass | tests/Feature/Report/RetryReportTest.php (all seven) |
| Criterion 24: Consent | pass | tests/Feature/Report/ConsentTest.php; NotifyReporterTest.php "tells the reporter nothing without consent" |
| Criterion 25: Logs | pass (partial: the sync flow is covered by event-property assertions, not by LogsTest's log capture) | tests/Feature/Report/LogsTest.php (both jobs, success and failure, submit through the queue); ForgetReporterTest.php "carries no report text in the job payload"; WebhookSyncTest.php "dispatches the sync and snapshot event pairs with no report or tracker text" |
| Criterion 26: POST reports | pass (deviation: the resource field is `public_status`, not `status`; build decision "Resource field name") | ReportApiTest.php "stores a member's…", "refuses a user without the submit ability", "refuses with 403… while feedback cannot be sent"; AttachmentApiTest.php "takes attachments as multipart…" |
| Criterion 27: GET reports | pass | ReportApiTest.php "lists the caller's…", "lists every report only with view-any and all", "filters the inbox", "pages with a cursor and sorts…" |
| Criterion 28: GET report | pass | ReportApiTest.php "shows a report to its sender without the internals", "shows every field but the ids to view-any", "answers 404 to a stranger…" |
| Criterion 29: PATCH consent | pass | ReportApiTest.php "lets only the sender change their consent", "keeps consent the sender's…" |
| Criterion 30: approve, retry, dismiss | pass | ReportApiTest.php "approves with manage, answering 202…", "retries with manage, answering 202", "dismisses with manage…", "refuses the sender the admin operations with 403" |
| Criterion 31: Attachment download | pass | tests/Feature/Http/AttachmentApiTest.php "serves the sender's…", "serves a pending or unscanned file to view-any only", "never serves an infected file…", "answers 404 to a stranger…" |
| Criterion 32: SLA and aging | pass | ReportModelTest.php "ages a report and makes it overdue…", "counts every waiting status towards the SLA"; ReportApiTest.php "flags overdue reports past the review SLA" |
| Criterion 33: History, OpenAPI, client | pass | HistoryTest.php "declares no history tool of its own, and gets Keen's"; tests/Feature/OpenApiTest.php (all five); tests/ArchTest.php "every action is reachable from the HTTP API and MCP" (Keystone `Parity::gaps`) |
| Criterion 34: HecklerServer | pass (deviation: web route `mcp/heckler`, not `api/mcp/heckler`, as Keystone ConfigShape requires; partial: stdio registration rests on `heckler.mcp.local` config and Keystone, with no Heckler test) | ReportToolsTest.php "declares one tool per route"; PackageTest.php "serves web mcp behind auth by default", "serves no web mcp when it is switched off" |
| Criterion 35: submit-feedback-tool | pass | tests/Feature/Mcp/SubmitFeedbackToolTest.php "takes the message…", "describes itself in product-neutral terms", "answers with the reference…", "promises an update only with consent", "records the surface and the serving server" |
| Criterion 36: Registration and act-as | pass | SubmitFeedbackToolTest.php "always records the signed-in user…", "is offered while feedback may be sent, filing on or off", "is not offered, and refuses…"; ReportToolsTest.php "offers the admin tools only to manage or view-any holders", "changes consent for the sender only" |
| Criterion 37: The agent | pass | tests/Feature/Triage/TriageAgentTest.php "registers the agent with cortex, with locked tools", "is not registered with cortex off…", "leaves the name to an agent registered under it first" |
| Criterion 38: Prompt | pass | TriageAgentTest.php "declares the prompt of criterion 38", "serves a prompt published in cortex in place of its own" |
| Criterion 39: Output schema | pass | TriageAgentTest.php "answers with the schema of criterion 39, its types from config" |
| Criterion 40: The only tool | pass | TriageAgentTest.php "holds exactly the search tool it was given", "makes cortex refuse a toolset override…"; tests/Feature/Triage/SearchOpenIssuesToolTest.php (all seven) |
| Criterion 41: Input handling | pass | TriageReportActionTest.php "sends the redacted message, the type and the page path only, fenced", "fences a prompt injection and never lets it pick a write target" |
| Criterion 42: Output guard | pass | tests/Feature/Triage/TriageDecisionTest.php (all thirteen) |
| Criterion 43: Spam flag | pass | TriageReportJobTest.php "routing › parks a flagged report and never files it"; TriageDecisionTest.php "flags spam and abuse" |
| Criterion 44: Cost and size limits | pass | TriageAgentTest.php "takes its steps, output tokens and timeout from config"; TriageReportActionTest.php "passes the configured provider, model and timeout…", "lets a provider error through…", "fails open to an untriaged decision when configured"; TriageReportJobTest.php "fails open after its last try" |
| Criterion 45: Fakes | pass | TriageReportActionTest.php "scripts decisions with fakeTriage, never calling a model", "asserts nothing was triaged"; `HecklerTriageAgent::fake` used in the same file |
| Criterion 46: The contract | pass | src/Domains/Tracker/Contracts/*; JiraTrackerTest.php "is the jira driver with every capability but native idempotency", "replaces the description and a comment for erasure"; FakeTrackerTest.php "supports only the capabilities it is given" |
| Criterion 47: Values | pass (partial: the GitHub state mapping belongs to the later driver; v1 proves Jira's) | JiraTrackerTest.php "maps jira state and resolution to a category", "takes cancelled resolutions from config"; values in src/Domains/Tracker/Values |
| Criterion 48: Errors | pass (partial: Linear and GitHub rate-limit forms belong to the later drivers) | JiraTrackerTest.php "turns a 429 into a rate-limit exception with Retry-After", "wraps other vendor errors without their body", "wraps a connection failure", "fails fast on missing config, naming the env var", "refuses to write outside the project" |
| Criterion 49: IssueBody and renderers | pass | tests/Unit/Tracker/IssueBodyTest.php; AdfRendererTest.php; MarkdownRendererTest.php |
| Criterion 50: The manager | pass | tests/Feature/Tracker/TrackerManagerTest.php (all six) |
| Criterion 51: NullTracker | pass | tests/Unit/Tracker/NullTrackerTest.php; TriageReportJobTest.php "waits for review with the null tracker…"; FileReportJobTest.php "defers on the null tracker" |
| Criterion 52: Capability matrix | pass (design target; Jira column built) | JiraTrackerTest.php (search, idempotency label, link, attachments, erasure); JiraSignatureValidatorTest.php; AdfRendererTest.php |
| Criterion 53: Jira transport | pass (partial: the request and connect timeouts are read from config but not asserted by a test) | JiraTrackerTest.php "follows no redirect", "authenticates with basic auth through the gateway when a cloud id is set" |
| Criterion 54: Jira auth | pass | JiraTrackerTest.php "fetches the oauth token once…", "leaves the audience out when it is empty", "forgets the token on a 401…", "gives up after one retry on a second 401", basic auth ×2, "fails fast on missing config…" (dataset `auth driver` => `jwt`) |
| Criterion 55: Jira search | pass | JiraTrackerTest.php "searches open issues in the project with minimal fields", "strips jql syntax from the terms", "sends no request for empty terms" |
| Criterion 56: Jira find() | pass | JiraTrackerTest.php "returns null for a missing issue", "never requests a malformed key", "returns null for an issue moved out of the project" |
| Criterion 57: Write guard | pass | JiraTrackerTest.php "refuses to write outside the project", "checks both issues before linking them as related", "refuses a link whose related issue is outside the project", "uploads an attachment…" (stubs and reads the issue first) |
| Criterion 58: Jira create() | pass | JiraTrackerTest.php "creates an issue with type, labels, idempotency label, priority and assignee", "falls back to the configured issue type…", "limits the summary to 250 characters"; TriageDecisionTest.php "never takes a write target, label, assignee, project or link type from the model" |
| Criterion 59: Jira idempotency lookup | pass | JiraTrackerTest.php "finds an issue by its idempotency label", "finds nothing for an unused idempotency key", "checks both issues before linking them as related" |
| Criterion 60: Config per call | pass | JiraTrackerTest.php "reads config on every call", "fails fast on missing config, naming the env var" |
| Criterion 61: Issue and comment bodies | pass | FileReportActionTest.php "builds the issue from the redacted report: message, context facts, triage", "comments on the open issue a verified duplicate repeats…"; ReporterIdentityTest.php |
| Criterion 62: FakeTracker | pass | tests/Feature/Tracker/FakeTrackerTest.php (all eight) |
| Criterion 63: Inbound channel | pass | tests/Feature/Sync/ChannelRegistrarTest.php (all seven) |
| Criterion 64: Signature verification | pass | tests/Unit/Tracker/JiraSignatureValidatorTest.php; WebhookSyncTest.php "starts no flow for a bad, missing or unknown-method signature, and Impex records the attempt", "fails closed…", "accepts a delivery signed with a previous secret…" |
| Criterion 65: Webhooks are hints | pass | WebhookSyncTest.php "ignores the status, project and text a payload claims…", "dedupes a replayed delivery id…"; JiraSignatureValidatorTest.php "reads only the issue and the event from a payload" |
| Criterion 66: SyncIssueAction | pass | WebhookSyncTest.php "resolves every report filed against a done issue…", "closes a report whose issue was cancelled", "moves a resolved report back to filed…", "keeps a report filed and fires ReportIssueLost once…" |
| Criterion 67: Reconcile | pass | tests/Feature/Sync/ReconcileTest.php (all nine) |
| Criterion 68: Inbound abuse | pass (partial: throttling is the host's `impex.routes` middleware, outside the package) | WebhookSyncTest.php "reads the issue once even when the tracker fails…", "dedupes a replayed delivery id…" |
| Criterion 69: No back-channel text | pass | WebhookSyncTest.php "ignores the status, project and text a payload claims…"; NotifyReporterTest.php "carries the reference… and nothing from the tracker"; ReportApiTest.php "shows a report to its sender without the internals" |
| Criterion 70: Redaction | pass | tests/Unit/PatternRedactorTest.php (all eight); SubmitReportTest.php "redaction › …"; TriageReportActionTest.php "sends the redacted message…"; FileReportActionTest.php "builds the issue from the redacted report…"; DismissReportTest.php "redacts the public note at rest…" |
| Criterion 71: Page | pass | SubmitReportTest.php "context › strips the query string and fragment of a page", "keeps the query string when stripping is off and drops the user agent…"; ReportModelTest.php "…never an IP address" |
| Criterion 72: Reporter identity | pass | tests/Feature/Report/ReporterIdentityTest.php (all seven); FileReportJobTest.php "fails the report at once when the pseudonym key is missing" |
| Criterion 73: Retention, export, erasure | pass (deviation: export and forget take the reporter morph, `ReporterData`) | tests/Feature/Privacy/ExportReporterTest.php; ForgetReporterTest.php (all eight); tests/Feature/Console/PrivacyCommandsTest.php; PruneCommandTest.php |
| Criterion 74: Attachments | pass | tests/Feature/Attachment/StoreAttachmentsTest.php; AttachmentBootTest.php; ScanAttachmentTest.php; AttachmentApiTest.php "refuses a renamed HTML file"; TriageReportActionTest.php "sends… the page path only" (no attachments to the LLM) |
| Criterion 75: LLM safety summary | pass | proven by criteria 37–44 and 70 above; DocsTest.php "covers the sections criterion 90 asks for" (OWASP mapping) |
| Criterion 76: Secrets | pass (partial: no single test checks that secrets never reach resources, MCP output or Keen entries) | ChannelRegistrarTest.php (`store_headers` holds the delivery id only); JiraTrackerTest.php "wraps other vendor errors without their body"; the tracker banner by code reference: config/heckler.php lines 371–375 |
| Criterion 77: Notifications, when | pass | tests/Feature/Notifications/NotifyReporterTest.php "tells a consenting reporter…", "…nothing without consent", "…while notifications are off", "notifies only for the statuses in notifications.on", "tells a report about each status once", "tells no one when the reporter is gone or cannot be notified" |
| Criterion 78: Notifications, what | pass | NotifyReporterTest.php "carries the reference, type… and nothing from the tracker", "sends on the channels in notifications.channels"; tests/Feature/Notifications/UnsubscribeTest.php (all six); PackageTest.php "publishes its config, migrations and views under their tags" |
| Criterion 79: Host override | pass | NotifyReporterTest.php "lets a host send its own message instead", "sends its own message when the host notifier declines" |
| Criterion 80: Config | pass (deviation: `mcp.web.route` is `mcp/heckler`) | PackageTest.php "documents every section of its config with a banner", "defaults to the safe values"; tracker banner at config/heckler.php lines 371–375 |
| Criterion 81: ConfigShape | pass | PackageTest.php "follows the suite config pattern", "refuses to boot with an unknown filing mode", "refuses to boot with an unknown reporter setting", "boots with every allowed filing mode and reporter setting" |
| Criterion 82: Keen | pass | tests/Feature/HistoryTest.php "decides who reads its history, refusing a guest", "serves the whole history only with heckler.audit.view", "lets a report's…", "records what people do with reports, labelled by reference, with the text redacted", "redacts the report text fields in every entry", "records nothing… with auditing off" |
| Criterion 83: Abilities | pass | PackageTest.php "declares its abilities, the member role getting only submit", "asks an ability by the name the config gives it"; ReportModelTest.php "policy › …" (five cases) |
| Criterion 84: Cortex | pass | HistoryTest.php "is pulled by cortex, each tool under the package's…"; TriageAgentTest.php "registers the agent with cortex…" |
| Criterion 85: Impex | pass | ChannelRegistrarTest.php "registers the heckler-sync-issue flow behind heckler.impex.enabled", "registers no channel while a switch is off…"; ReconcileTest.php "runs without webhooks, in poll-only mode" |
| Criterion 86: Atrium module | pass (deviation: no shell-wide action, decision Q-5; type labels from `atrium.integrations.heckler.types`) | tests/Feature/AtriumModuleTest.php (all five); atrium/test/integration.test.ts (all eight); atrium/test/pages.test.ts (all fourteen); atrium/test/widget.test.ts (all eight) |
| Criterion 87: Accessibility | pass (partial: axe-core at `wcag22aa` and keyboard checks pass; contrast, target size, reflow, text spacing and focus-not-obscured are recorded in build.md as checked only by hand, and no manual browser pass has been made yet) | atrium/test/accessibility.test.ts (all nine); atrium/test/widget.test.ts "by keyboard alone › reaches every control with Tab, in order, and sends with Enter" |
| Criterion 88: Host hooks | pass | PackageTest.php "passes every switch when the host sets no gate", "asks the host gate per call…", "resolves the organization through the host hook", "reads facts, the report url and the notifier through the host hooks", "binds the redactor…"; TrackerManagerTest.php "resolves a driver registered with extendTracker", "swaps in the fake for every name" |
| Criterion 89: Console | pass | tests/Feature/Console/RetryCommandTest.php; ReconcileTest.php "syncs one issue now with --issue…"; PruneCommandTest.php; PrivacyCommandsTest.php "prints the export of the default user type as JSON", "exports another user type with --type", "forgets a user…" |
| Criterion 90: README | pass | tests/Unit/DocsTest.php "covers the sections criterion 90 asks for", "documents the decisions hosts must act on" |
| Criterion 91: CHANGELOG, Boost skill, DocsTest | pass (deviation: DocsTest sits in tests/Unit) | tests/Unit/DocsTest.php "names every config section…", "names every MCP tool", "names every ability", "names every facade hook", "names every console command", "ships a changelog entry and the Boost skill" |
| Criterion 92: Coverage drawn from the legacy app | pass (deviation: the renderer tests sit in tests/Unit/Tracker; the deleted-reporter case is in ReporterIdentityTest.php) | tests/Unit/Tracker/AdfRendererTest.php; tests/Feature/Tracker/JiraTrackerTest.php; tests/Feature/Mcp/SubmitFeedbackToolTest.php; tests/Feature/Report/TriageReportJobTest.php, FileReportJobTest.php; ReporterIdentityTest.php "renders a deleted reporter as —" |
| Criterion 93: New tests | pass | every listed case is cited under criteria 6–91 above; Parity, ConfigShape and DocsTest in ArchTest.php, PackageTest.php and DocsTest.php; ArchTest "it will not use dd(), ddd(), env(), or exit()" |
| Criterion 94: Gate | pass | `composer test` exit 0; Atrium `pnpm test` exit 0 (see Gates) |

## Failures

None.

## Weakly proven (not failing, worth a follow-up)

- Criterion 25: no log-capture test for the sync flow; only its event properties are asserted.
- Criterion 34: stdio registration (`heckler.mcp.local`) has no Heckler test.
- Criterion 53: Jira request and connect timeouts are not asserted.
- Criterion 76: no test that tracker secrets never reach resources, MCP output or Keen entries.
- Criterion 87: the manual WCAG 2.2 AA checks are listed in build.md but have not been made in a browser.

## Tasks to reopen

None.
