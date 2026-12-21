# Verification: Keen 4 history and redaction

Date: 2026-12-18 · Result: PASS

Run in the job worktree with Keen 4.0 (`Keen--2026-12-18-1750-history-is-opt-in-per-package` @ 95fc410) and Keystone (`Keystone--2026-12-18-1414-mcp-schemas-accept-json-objects` @ cc12fba) linked through the gitignored `composer.local.json` (D5). Test paths are relative to the package root.

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: Keen `^4.0`, no `redact()` | pass | tests/Feature/ComposerTest.php "requires what it stands on and nothing else"; PHPStan (level of `phpstan.neon.dist`) passes against Keen 4, where `AuditHooks::redact()` does not exist; src/HecklerServiceProvider.php `registerAuditHooks()` |
| Criterion 2: `keen` config section | pass | tests/Feature/HistoryTest.php "serves its history on both surfaces by default, read strictly as booleans"; tests/Feature/PackageTest.php "documents every section of its config with a banner", "follows the suite config pattern"; tests/Unit/DocsTest.php "names every config section in the README configuration section" |
| Criterion 3: route in Heckler's group | pass | HistoryTest.php "serves its history on both surfaces by default…", "registers the history route inside its own group, behind its middleware" |
| Criterion 4: no route unless boolean true | pass | HistoryTest.php "registers no history route while heckler.keen.history.routes is off" (`false`, `"true"`) |
| Criterion 5: history tool in `createContext()` | pass | HistoryTest.php "offers no history tool while heckler.keen.history.mcp is off" (`false`, `1`), "adds the history tool once, however often the context is built", "declares no history tool of its own, and offers Keen's while it audits", "records nothing and offers no history tool with auditing off" |
| Criterion 6: `redactFor(ReportModel::class)` | pass | HistoryTest.php "redacts the report text fields in every entry about a report, and only there" |
| Criterion 7: no report text in history | pass | HistoryTest.php "records what people do with reports, labelled by reference, with the text redacted" |
| Criterion 8: history rule | pass | HistoryTest.php "decides who reads its history, refusing a guest", "serves the whole history only with heckler.audit.view", "lets a report's sender and view-any read that report's history, and nobody else", "lets every signed-in user read the history while authorization is off" |
| Criterion 9 (v1 AC 25): sync flow leaks nothing | pass | tests/Feature/Sync/WebhookSyncTest.php "writes no report text, tracker text or reporter identity to a log line, job payload or event while it syncs" (issue done, issue gone, tracker fails) |
| Criterion 10 (v1 AC 53): Jira timeouts | pass | tests/Feature/Tracker/JiraTrackerTest.php "sends every api request with the configured request and connect timeouts, and no retry", "falls back to 20 and 10 seconds for an unset or non-numeric timeout, and never below one second" |
| Criterion 11 (v1 AC 76): no secrets | pass | tests/Feature/Privacy/SecretsTest.php "keeps every tracker secret out of resources, mcp output, keen entries and logs" (OAuth, basic auth, a 500 echoing the credentials) |
| Criterion 12: no stray HTTP | pass | tests/TestCase.php `setUp()` line 61 `Http::preventStrayRequests()` (already present from v1; confirmed, unchanged) |
| Criterion 13: gates | pass | see below |
| Tasks | pass | every box in tasks.md ticked |
| Full gate | pass | `composer test` exit 0: PHPStan 0 errors, Pint pass, type coverage 100.0 %, Pest 952 passed (3338 assertions) |
| Standards drift | pass | `vendor/bin/ringside check` exit 0 ("check passed") |
| Atrium typecheck | pass | `pnpm typecheck` (vue-tsc) exit 0 |
| Atrium tests | pass | `pnpm test` (vitest) exit 0: 5 files, 46 tests |
| Atrium build | pass | `pnpm build` exit 0; `dist/atrium/` unchanged |

## v1 weak proofs

| v1 criterion | Now |
| --- | --- |
| 25 Logs | Proven for the sync flow by log, job-payload and event capture (criterion 9). |
| 34 HecklerServer stdio | Still noted: stdio registration (`heckler.mcp.local`) rests on Keystone, no Heckler test. Out of scope. |
| 53 Jira transport | Timeouts and no-redirect asserted on the Guzzle options (criterion 10). |
| 76 Secrets | One test across resources, MCP output, history, Keen entries and logs (criterion 11). |
| 87 Accessibility | Still noted: the manual WCAG 2.2 AA checks in build.md are not yet made in a browser. Out of scope. |

## Notes

- The committed `composer.json` requires `refactor-circus/keen` `^4.0`; Cortex 3.2 and Impex 3.0 still require `^3.0`, so CI cannot resolve it until Keen 4.0 is tagged and they allow it (their own specs). Locally it installs through the inline aliases in `composer.local.json`.
- Standards feedback: `architecture/service-providers` names a `loadHistoryRoutes()` helper that no package provides; recorded in `docs/agent/standards-feedback.md`.

## Failures

None.

## Tasks to reopen

None.
