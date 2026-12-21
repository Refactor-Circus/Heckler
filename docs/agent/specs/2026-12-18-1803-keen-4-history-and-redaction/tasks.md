# Tasks: Keen 4 history and redaction

## Group 1: Keen 4 opt-in and scoped redaction
depends on: none
files: composer.json, config/heckler.php, src/Domains/Report/routes.php, src/Mcp/HecklerServer.php, src/HecklerServiceProvider.php, tests/Feature/HistoryTest.php, tests/Feature/ComposerTest.php, tests/Feature/PackageTest.php, README.md, CHANGELOG.md
criteria: 1, 2, 3, 4, 5, 6, 7, 8

- [x] 1.1 Write tests: flags default true and strict; route in the group with its middleware; no route with the flag off or `"true"`; no tool with the flag off or `1`; tool added once; scoped redaction; Keen 4 requirement; `keen` config section
- [x] 1.2 Add the `keen.history` config section with its banner; call `Keen::historyRoutes('heckler')` in the Report routes; `createContext()` with `Keen::historyTools('heckler')`; `redactFor(ReportModel::class, ...)`; require `keen ^4.0`
- [x] 1.3 README and CHANGELOG
- [x] 1.4 Run composer test:unit; all green

## Group 2: Strengthen v1 weak proofs
depends on: 1
files: tests/Feature/Sync/WebhookSyncTest.php, tests/Feature/Tracker/JiraTrackerTest.php, tests/Feature/Privacy/SecretsTest.php
criteria: 9, 10, 11, 12

- [x] 2.1 Sync-flow leak capture (logs, job payloads, Heckler events) for a done issue, a lost issue and a failing tracker
- [x] 2.2 Jira timeouts and no-redirect asserted on the Guzzle options; fallbacks for unset, non-numeric and zero
- [x] 2.3 Secrets test through the real Jira driver (OAuth, basic, echoing 500) across resources, MCP, history, Keen entries and logs
- [x] 2.4 Confirm `Http::preventStrayRequests()` in `tests/TestCase.php::setUp()`
- [x] 2.5 Run composer test:unit; all green

## Group 3: Gate
depends on: 1, 2
files: none
criteria: 13

- [x] 3.1 Write no test (gate only)
- [x] 3.2 composer test, ringside check, Atrium typecheck, test and build
- [x] 3.3 Run composer test:unit; all green
