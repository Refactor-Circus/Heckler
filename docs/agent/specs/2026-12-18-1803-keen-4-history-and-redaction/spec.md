# Keen 4 history and redaction

Follow-up to `2026-12-18-1309-heckler-v1-capture-triage-file-and-sync`. Decisions D1–D7 in `shape.md` were decided during build, pending owner review.

## Goal

Heckler keeps serving its history on its own signed-in surfaces under Keen 4.0, with its report fields redacted only in entries about reports; and the v1 criteria verified only weakly (25, 53, 76) are proven by tests.

## Acceptance criteria

1. `composer.json` requires `refactor-circus/keen` `^4.0`; nothing in `src/` calls the removed `AuditHooks::redact()`.
2. `config/heckler.php` has a `keen` section, after `audit`, with a banner, holding `history.routes` (`HECKLER_KEEN_HISTORY_ROUTES`) and `history.mcp` (`HECKLER_KEEN_HISTORY_MCP`), each coerced with `filter_var(..., FILTER_VALIDATE_BOOLEAN)` and `true` by default. The README configuration table names the section.
3. With the defaults, `heckler.history.index` is `GET api/heckler/history`, registered by `Keen::historyRoutes('heckler')` inside Heckler's route group, so it carries `routes.middleware` (`api`, `auth:api`) and `package = heckler`.
4. With `heckler.keen.history.routes` set to anything but the boolean `true` (`false`, the string `"true"`) at boot, no history route is registered, and Heckler's other routes still are.
5. `HecklerServer::createContext()` offers `TOOLS` plus `Keen::historyTools('heckler')`: `list-heckler-history-tool` while `heckler.keen.history.mcp` is `true` and auditing is on; not while the flag is anything else (`false`, `1`) or `heckler.audit.enabled` is off. Building the context twice offers the tool once. `TOOLS` itself never names it.
6. Keen redacts `message`, `metadata`, `page`, `user_agent` and `public_note` in entries whose subject is a report (`redactFor(ReportModel::class, ...)`), and those names are not global redactions (`redacted()`), so other packages' fields of the same name are not hidden.
7. Recording a report's lifecycle still stores and serves no report text, page, metadata, attachment name or public note (v1 AC 82, unchanged behaviour on Keen 4).
8. Heckler's history rule still decides: a guest gets 401; the whole history needs `heckler.audit.view`; one report's history needs `view` on it; with authorization off every signed-in user reads it.
9. **(v1 AC 25)** A webhook sync, when the issue is done, gone, or the tracker fails, writes no report message, metadata, public note, tracker summary or description, or reporter name or email to a log line, a queued job payload or a Heckler event (serialized as a queue would carry it).
10. **(v1 AC 53)** Every Jira REST request is sent with Guzzle `timeout` and `connect_timeout` from `tracker.jira.timeout.request` / `.connect` and `allow_redirects` false; an unset or non-numeric value falls back to 20 / 10 seconds, and zero is raised to 1.
11. **(v1 AC 76)** Filing through the real Jira driver over OAuth, over basic auth, and against a 500 whose body echoes the credentials, no OAuth client secret, access token, API token (or its Basic header), webhook secret or previous webhook secret appears in the API show or index resource, the MCP show, list or history tool output, `GET history`, Keen's stored entries, the stored report, or a log line.
12. `tests/TestCase.php` calls `Http::preventStrayRequests()` in `setUp()`, so no test reaches a real tracker or model.
13. `composer test`, `vendor/bin/ringside check` and the Atrium `typecheck`, `test` and `build` pass.

## Design

- `config/heckler.php`: `'keen' => ['history' => ['routes' => filter_var(env(...), FILTER_VALIDATE_BOOLEAN), 'mcp' => ...]]`.
- `src/Domains/Report/routes.php`: `Keen::historyRoutes('heckler');` last. Keen reads the flag when the routes load (`route:cache` freezes it; the README says so).
- `src/Mcp/HecklerServer.php`: `createContext()` assigns `$this->tools = [...self::TOOLS, ...Keen::historyTools('heckler')]` and returns `parent::createContext()` (Keystone's server, which still merges `McpHooks` tools).
- `src/HecklerServiceProvider.php`: `->redactFor(ReportModel::class, ...self::AUDIT_REDACTED)`; comments updated. The history rule is unchanged.
- Tests: `HistoryTest` (AC 2–8), `ComposerTest`, `PackageTest` (AC 1, 2), `WebhookSyncTest` (AC 9), `JiraTrackerTest` (AC 10), new `Privacy/SecretsTest` (AC 11).
- Docs: README configuration row, `GET history` row with its name and flag, the history tool in the MCP table; CHANGELOG Unreleased.

## Out of scope

- Cortex and Impex Keen 4 support (their own specs; until they allow `^4.0`, CI cannot resolve the committed manifest).
- v1 AC 34 (stdio registration has no Heckler test; it rests on Keystone) and AC 87 (manual WCAG 2.2 AA checks in a browser): still noted, unchanged.
- Changing what Heckler audits or who may read its history.

## Risks and open questions

- The committed `composer.json` (`keen ^4.0`) is not installable until Keen 4.0 is tagged and Cortex/Impex accept it; locally it is installed through `composer.local.json` aliases (D5).
- Entries already in a host's log are not rewritten by Keen 4 (Keen's own note); Heckler never wrote report text to them.
