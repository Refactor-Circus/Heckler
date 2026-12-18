# Tasks: Heckler v1

Paths are relative to the package root. `Domains/X` means `src/Domains/X`. Groups run sequentially (each runs `composer test:unit` itself) because they build on one another's classes.

## Group 1: Package shell, config, support
depends on: none
files: composer.json, config/heckler.php, src/Heckler.php, src/Facades/Heckler.php, src/HecklerServiceProvider.php, src/Exceptions/*, src/Mcp/HecklerServer.php, src/Support/Tables.php, src/Support/Authorization/HecklerAbilities.php, src/Support/Redaction/*, src/Domains/DomainServiceProvider.php, src/Domains/{Report,Attachment,Triage,Tracker,Sync}/*ServiceProvider.php, tests/TestCase.php, tests/Pest.php, tests/ArchTest.php, tests/Feature/PackageTest.php, tests/Feature/ComposerTest.php, tests/Unit/PatternRedactorTest.php, testbench.yaml, workbench/app/Providers/WorkbenchServiceProvider.php, phpstan.neon.dist
criteria: 1, 2, 3, 4, 70, 80, 81, 83 (abilities), 88 (gate, organization, facts, redact, scan, report-url, notify hooks)

- [x] 1.1 Write tests: ComposerTest (requirement list, no forbidden packages, suggest ext-gd, repositories, gate script, extra.atrium), PackageTest (Keystone registration, ConfigShape, abilities and member grants, bad `filing.mode`/`include_reporter` throw at boot, gate switches), PatternRedactorTest (every default pattern as a dataset, counts, host rule after defaults), ArchTest (domain boundaries, requirement list, no env() outside config, no class_exists on siblings, no literal tables)
- [x] 1.2 Implement the provider on Keystone `PackageServiceProvider`, the full banner-documented config, `Tables`, `HecklerAbilities`, `HecklerException` and `PseudonymKeyMissingException`, the `Heckler` class with its per-call hooks and the facade, `Redactor` + `PatternRedactor`, the domain providers, an empty `HecklerServer`
- [x] 1.3 Run composer test:unit; all green

## Group 2: Tracker domain
depends on: 1
files: src/Domains/Tracker/**, src/Heckler.php (extendTracker, fakeTracker), tests/Feature/Tracker/*, tests/Unit/Tracker/*, tests/Fixtures/Jira/*
criteria: 46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 62, 64 (JiraSignatureValidator), 92 (AdfRendererTest, JiraTrackerTest)

- [x] 2.1 Write tests: AdfRenderer, MarkdownRenderer (fences, escaping, mentions, auto-links), IssueBody, TrackerManager (jira, null, extend, unknown), NullTracker, JiraTracker on `Http::fake` (oauth token reuse, 401 refresh, basic, search JQL and sanitising dataset, empty terms, find/malformed/404/moved, create with labels and idempotency label and assignee and priority, findByIdempotencyKey, link, attach, comment returns id, redactIssue/redactComment, write guard refusals, 429 Retry-After, fail-fast config dataset), JiraSignatureValidator (valid, bad, missing, unknown method, no secret, rotated secret), FakeTracker assertions and transition
- [x] 2.2 Implement the contract, capability interfaces (incl. RedactsContent), enums, values, IssueBody, renderers, exceptions, TrackerManager (singleton) and `Tracker` binding, NullTracker, JiraTracker (+ auth, state mapping), JiraSignatureValidator, JiraWebhookParser, FakeTracker, `Heckler::extendTracker()` and `Heckler::fakeTracker()`
- [x] 2.3 Run composer test:unit; all green

## Group 3: Attachment domain
depends on: 2
files: src/Domains/Attachment/**, database/factories/AttachmentModelFactory.php, tests/Feature/Attachment/*
criteria: 8, 74 (sniffing, limits, storage, EXIF stripping, scanning)

- [x] 3.1 Write tests: name sanitising, mime sniffed from content (renamed HTML refused, SVG refused), size/dimension limits, random private path, EXIF stripped by re-encoding, scan hook (clean, infected, none gives unscanned), boot fails fast without ext-gd when stripping is on (by a seam)
- [x] 3.2 Implement AttachmentModel (+ lifecycle events, MassPrunable on attachment_days), ScanStatus, StoreAttachmentsAction, ScanAttachmentAction + job, MimeSniffer, ImageSanitiser, ScanResult, factory states clean() and infected()
- [x] 3.3 Run composer test:unit; all green

## Group 4: Report model and actions
depends on: 3
files: database/migrations/*_create_heckler_tables.php, database/factories/ReportModelFactory.php, src/Domains/Report/{Models,Enums,Data,Support,Actions,Events,Policies}/**, tests/Feature/Report/{ReportModelTest,StatusTest,SubmitReportTest,ApproveReportTest,DismissReportTest,RetryReportTest,ConsentTest,PruneTest}.php
criteria: 5, 6, 7, 9, 10 (model pruning), 11, 12, 13, 14, 18, 22, 23, 24, 32, 71

- [x] 4.1 Write tests: transitions and public-status derivation (datasets), submit (row, reference, idempotency key, trimming, type default, consent time, context capture with page query stripped, no IP, attachments through StoreAttachmentsAction), guards (per-user, per-org, repeat, links) as ValidationException, approve overrides and status guard, dismiss (filed refused), retry (statuses, stale), consent owner-only, overdue, prune (0, null, 180; attachments go too), factory states
- [x] 4.2 Implement the migration (both tables), ReportModel (+ lifecycle events, casts, MassPrunable, attachments relation), enums, ReportStatus::canTransitionTo, PublicStatusResolver, ReportContext, SubmitReportData, ApproveReportData, the actions with event pairs, ReportPolicy, factory
- [x] 4.3 Run composer test:unit; all green

## Group 5: Triage domain
depends on: 2
files: src/Domains/Triage/**, src/Heckler.php (fakeTriage), tests/Feature/Triage/*
criteria: 37, 38, 39, 40, 41, 42, 43, 44, 45

- [x] 5.1 Write tests: agent locked to exactly one tool, Cortex rejects a toolset override, registration in AgentRegistry and not with cortex off, the code prompt (product description, untrusted-data paragraph, types), a published prompt override is served, fencing and fence-tag neutralising, redacted message and no identity in the prompt, the output guard dataset (unknown enums, invented key, over-long summary, empty summary fallback), asNew/untriaged, search tool records candidate keys and fences summaries, timeout and max tokens passed, fakes
- [x] 5.2 Implement HecklerTriageAgent, SearchOpenIssuesTool (bind), TriageDecision, TriageReportAction (input: redacted text, type, page path), `Heckler::fakeTriage()`
- [x] 5.3 Run composer test:unit; all green

## Group 6: Pipeline and filing
depends on: 4, 5
files: src/Domains/Report/{Jobs,Listeners}/**, src/Domains/Report/Actions/FileReportAction.php, src/Domains/Report/Support/{IssueBodyBuilder,Pseudonym}.php, src/Domains/Report/Events/ReportKeptInInboxActionEvent.php, tests/Feature/Report/{TriageReportJobTest,FileReportJobTest,FileReportActionTest,PipelineTest,LogsTest,ReporterIdentityTest}.php
criteria: 12, 12a, 16, 17, 19, 20, 21, 25, 61, 72, 75, 92 (job tests), 93 (review mode, reviewer's duplicate refused, ambiguous create retry, inbox types, spam flag, injection fixture, outbound cap, attachments wait)

- [x] 6.1 Write tests: listener dispatch rules, TriageReportJob claim/lost claim/routing/rate-limit release/failed(), FileReportJob allowed check/claim/cap/scan wait/rate-limit release/failed(), FileReportAction (already filed by key, verified duplicate comments and stores comment id, unverified duplicate filed new, new with link, link failure swallowed, attachments uploaded or listed, body facts, redaction before the tracker), include_reporter none/pseudonymous/identity (deleted user "—", missing key throws), prompt injection never changes the target, logs and job payloads never contain the message
- [x] 6.2 Implement StartReportPipeline, TriageReportJob, FileReportJob, FileReportAction, IssueBodyBuilder, Pseudonym, ReportKeptInInboxActionEvent
- [x] 6.3 Run composer test:unit; all green

## Group 7: Two-way sync
depends on: 6
files: src/Domains/Sync/**, src/Domains/Report/Actions/ApplyIssueSnapshotAction.php, src/Domains/Report/Events/{IssueSnapshotApplying,IssueSnapshotApplied,ReportIssueLost,ReportPublicStatusChanged}*.php, tests/Feature/Sync/*, tests/Fixtures/Jira/webhooks/*
criteria: 63, 64, 65, 66, 67, 68, 69, 85

- [x] 7.1 Write tests through Impex's channel endpoint with signed fixtures: valid signature syncs; bad, missing, unknown-method signature start no flow; no secret fails closed; rotated secret accepted; replayed delivery deduped; forged payload status ignored; done resolves every linked report; reopen goes back to filed; lost issue fires ReportIssueLost; channel merged into impex.channels and a host channel left alone; reconcile batches, honours max_per_run, stops on a rate limit, runs without webhooks
- [x] 7.2 Implement ChannelRegistrar, SyncIssueFlow, SyncIssueAction, ApplyIssueSnapshotAction (Report), the events, SyncCommand (`heckler:sync`)
- [x] 7.3 Run composer test:unit; all green

## Group 8: HTTP API, MCP, Keen
depends on: 6
files: src/Domains/Report/routes.php, src/Domains/Report/Http/**, src/Domains/Report/Mcp/**, src/Domains/Report/Resources/**, src/Domains/Attachment/Http/**, src/Mcp/HecklerServer.php, tests/Feature/Http/*, tests/Feature/Mcp/*, tests/Feature/HistoryTest.php, tests/Pest.php (parity)
criteria: 15, 26, 27, 28, 29, 30, 31, 33 (parity), 34, 35, 36, 82, 83 (policy), 84, 93 (HTTP authorization, abuse guards over HTTP and MCP, edge limiter)

- [x] 8.1 Write tests: every route by name (201/202/404/401/403), owner vs view-any fields, filters and overdue, consent owner-only, attachments served with nosniff/no-store and never infected, edge limiter 429 with Retry-After, guards 422 over HTTP and tool errors over MCP, submit tool input/response/registration/no act-as, admin tools registration, Keen audit labels and redaction, history rule, Parity
- [x] 8.2 Implement the routes, requests with persist(), controllers, ReportResource and AttachmentResource, MCP requests and tools, HecklerServer TOOLS, the limiter, the Keen hooks and history rule
- [x] 8.3 Run composer test:unit; all green

## Group 9: Notifications, privacy commands, console
depends on: 7, 8
files: src/Domains/Report/Notifications/**, src/Domains/Report/Listeners/NotifyReporterListener.php, src/Domains/Report/Actions/{ExportReporterAction,ForgetReporterAction}.php, src/Domains/Report/Jobs/RedactTrackerCopyJob.php, src/Domains/Report/Console/**, src/Domains/Report/Http/Controllers/UnsubscribeController.php, resources/views/**, tests/Feature/Notifications/*, tests/Feature/Privacy/*, tests/Feature/Console/*
criteria: 10 (prune command), 73, 77, 78, 79, 89

- [x] 9.1 Write tests: notification only with consent, once per status, the configured statuses, never tracker fields, signed unsubscribe GET/POST and List-Unsubscribe headers, notifyUsing override; export JSON; forget deletes rows and files, queues RedactTrackerCopyJob where supported and records the rest; prune; retry command flags
- [x] 9.2 Implement the listener, notification and views, unsubscribe route and controller, export/forget actions and RedactTrackerCopyJob, the console commands
- [x] 9.3 Run composer test:unit; all green

## Group 10: OpenAPI, TypeScript client, Atrium module
depends on: 9
files: openapi.json, client/**, atrium/**, dist/atrium/**, workbench/app/Providers/WorkbenchServiceProvider.php, tests/Feature/OpenApiTest.php, tests/Feature/AtriumModuleTest.php, .github/workflows/tests.yml
criteria: 33, 86, 87

- [ ] 10.1 Write tests: OpenApiTest (document matches the routes), AtriumModuleTest (integration.json, build hash); in atrium/: component tests with axe-core at wcag22aa for the widget and both screens, keyboard-only submit
- [ ] 10.2 Implement `composer client:generate` output, the client package, the Atrium module (nav, inbox and my reports, report screen, `heckler.send` widget), build dist/atrium
- [ ] 10.3 Run composer test:unit and the atrium tests; all green

## Group 11: Docs
depends on: 10
files: README.md, CHANGELOG.md, resources/boost/skills/heckler-development/SKILL.md, tests/Feature/DocsTest.php
criteria: 90, 91

- [x] 11.1 Write DocsTest: README names every config section, MCP tool, ability, hook and console command
- [x] 11.2 Write README, CHANGELOG and the Boost skill
- [ ] 11.3 Run composer test; all green
