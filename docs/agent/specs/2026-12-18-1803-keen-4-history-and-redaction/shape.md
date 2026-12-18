# Keen 4 history and redaction — Shaping Notes

## Scope

A follow-up to Heckler v1 (`2026-12-18-1309-heckler-v1-capture-triage-file-and-sync`, merged into this job branch first). One package: Heckler. No backwards compatibility is needed (owner); Heckler has not been tagged yet.

1. **Keen 4 history.** Keen 4.0 stops injecting a package's history route and MCP tool and removes the global `AuditHooks::redact()`. Heckler opts in:
   - `heckler.keen.history.routes` and `heckler.keen.history.mcp`, strict booleans (`filter_var(..., FILTER_VALIDATE_BOOLEAN)`), default `true`: both Heckler surfaces are signed-in or staff surfaces (`auth:api` on the API; the MCP server behind its auth).
   - `Keen::historyRoutes('heckler')` inside Heckler's own route group (the Report domain's routes file, loaded with `loadApiRoutesFrom()`).
   - `Keen::historyTools('heckler')` spread into `HecklerServer::createContext()`, assigned from `TOOLS`.
   - `->redact(...)` becomes `->redactFor(ReportModel::class, ...)`: the redacted fields are the report's own.
   - Require `refactor-circus/keen` `^4.0`.
2. **Weak v1 proofs.** Strengthen, in tests, the criteria v1 verification marked weakly proven where feasible: AC 25 (log capture across the sync flow), AC 53 (Jira request and connect timeouts asserted), AC 76 (no tracker secret in resources, MCP output, Keen entries or logs). AC 34 (stdio registration) and AC 87 (manual WCAG checks) stay noted, not changed.
3. **Stray HTTP.** Confirm `Http::preventStrayRequests()` is in the test base (added after an accidental real model call).

## Decisions

All decided during build, pending owner review.

- **D1. Both flags default on.** Heckler's API sits behind `auth:api` and its MCP server behind auth, so both are signed-in surfaces in Keen's sense (UPGRADE "Steps for packages" 1). Env: `HECKLER_KEEN_HISTORY_ROUTES`, `HECKLER_KEEN_HISTORY_MCP`.
- **D2. New `keen` config section**, after `audit`, with its own banner (the suite config pattern and `PackageTest` require one per section). Not folded into `audit`, because Keen reads `{key}.keen.history.*` by name.
- **D3. Route in the Report routes file.** That file is the package's main API group (`heckler.` names, `api/heckler` prefix, `routes.middleware`), so the route stays `heckler.history.index` at `api/heckler/history` as in v1, and OpenAPI/client are unchanged.
- **D4. `redactFor(ReportModel::class, ...)` only.** No `redactEverywhere()`: Heckler's action events carry ids, references, statuses and counts, never report text (v1 AC 25), so no entry about another subject carries those fields. Attachments are never a subject.
- **D5. Local linking.** Keen 4.0 (`Keen--2026-12-18-1750-history-is-opt-in-per-package`) and Keystone (`Keystone--2026-12-18-1414-mcp-schemas-accept-json-objects`) are linked by path in the gitignored `composer.local.json`, inline-aliased (`4.0.x-dev as 3.99.0`) because Cortex 3.2 and Impex 3.0 still require Keen `^3.0`. The committed `composer.json` requires `^4.0`: CI installs only once Keen 4.0 is tagged and Cortex and Impex allow it.
- **D6. Timeouts proven at the transport.** A Guzzle global middleware (`Http::globalMiddleware`) records the options each Jira REST request is sent with, so the test sees `timeout`, `connect_timeout` and `allow_redirects` as Guzzle gets them.
- **D7. Secrets test through the real Jira driver** on `Http::fake`, over OAuth, basic auth and a 500 that echoes the credentials, then reads every surface back (API show and index, MCP show, list and history tool, `GET history`, Keen's stored entries, the stored report, log lines).

## Context

- Keen 4.0: `UPGRADE.md` "Upgrading to 4.0 from 3.x" and `README.md` in the Keen worktree; `Keen::historyRoutes()`, `Keen::historyTools()`, `Keen::servesHistory()` (strict `=== true`), `AuditHooks::redactFor()` / `redactedFor()`.
- v1 verification: `docs/agent/specs/2026-12-18-1309-heckler-v1-capture-triage-file-and-sync/verification.md`, "Weakly proven".
- `tests/TestCase.php` `setUp()` already calls `Http::preventStrayRequests()`; `JiraTrackerTest` also calls it in its `beforeEach`.
- No UI change; no visuals.

## Standards

- architecture/dependencies: Keen is the audit/history package Heckler requires; version bump.
- architecture/configuration: one banner per section, strict boolean flags, safe defaults.
- architecture/service-providers: the provider's audit hooks and history rule.
- http/routes: the history route joins Heckler's config-driven group and `heckler.*` names.
- http/authorization: the history rule still decides who reads it; guests refused.
- testing/test-layers: drivers on `Http::fake`, no stray requests, routes by name.
