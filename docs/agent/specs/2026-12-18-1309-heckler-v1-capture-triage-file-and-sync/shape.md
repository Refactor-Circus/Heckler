# Heckler v1 — Shaping Notes

Shaped from the approved draft spec, revision 2:
`<host-app>/docs/agent/product/parity/new-packages/feedback/` (brief, shape, spec, references, standards, meta).
That draft is the requirements baseline. Its `host-glue.md` is host work for the secret app and is not part of this package.

## Scope

A standalone suite package, `refactor-circus/heckler` (namespace `RefactorCircus\Heckler`, config and package key `heckler`), for any Laravel host. Product feedback end to end, the loop Canny, Productboard, Linear's customer requests and the Intercom and Zendesk feedback tools run:

1. **Capture**: an MCP tool, a JSON API and an accessible Atrium widget; types (bug, idea, question, praise, other), consent to be contacted, context, optional screenshot attachments (off by default).
2. **Store**: reports with an internal pipeline status and a reporter-facing public status; an admin inbox with SLA and aging.
3. **Protect**: redaction before anything leaves, minimisation, retention, export, erasure, abuse guards.
4. **Triage**: a locked-tool Cortex agent that only advises; `review` (default) or `auto` filing.
5. **File**: a capability-based `Tracker` contract designed against Jira, Linear and GitHub Issues; `jira` and `null` drivers in v1; idempotent; ADF and Markdown renderers.
6. **Sync**: Jira webhooks through an Impex inbound channel (webhook as a hint, the API as the truth), plus a scheduled reconcile.
7. **Notify**: reporters who consented, when the public status changes; one-click withdrawal.
8. **Integrations**: Keen, Keystone abilities (Guardian), Cortex, Impex, Atrium, OpenAPI and a TypeScript client.

Later (draft D-11): voting, themes and clustering, NPS and CSAT, a public status page, SLA alerts, the Linear and GitHub drivers, Linear customer requests, attachments over MCP, anonymous submissions, an Impex flow for outbound filing.

## Decisions

The draft's D-1 to D-11 stand as written (persisted reports with two statuses; Heckler owns a capability-based tracker contract; config flags plus `gateUsing()`, never Pennant; a driver-neutral `IssueBody`; idempotent filing by a per-report key; triage advises and code writes; Impex for inbound sync; privacy by design; a tight v1). The open questions were delegated by the product owner and are recorded in `decisions.md` as **decided during build, pending owner review**:

- Q-1 name: **Heckler**.
- Q-2 outbound filing: a plain queued job, not an Impex flow.
- Q-3 `filing.mode` default: `review`.
- Q-4 attachments: in v1 behind `attachments.enabled`, off by default.
- Q-5 shell action: Atrium has no module-level shell action, so v1 ships the `heckler.send` widget, a nav item and the screens.
- Q-6 questions and praise: inbox only, plus a host hook event (`ReportKeptInInboxActionEvent`) a host can route from.
- Q-7 erasure in the tracker: `forget` redacts the text Heckler wrote (issue description it created, comment it posted) where the driver supports edits (`RedactsContent`), else records the key for the host.
- Q-8 Jira webhooks: admin-registered webhooks with a shared secret only.
- Q-9 Linear customer requests: later, with the Linear driver.
- Q-10 pseudonym: a dedicated `heckler.pseudonym_key`, not `app.key`.

Naming that follows from the package name: classes `Heckler*` where the draft said `Feedback*` (`HecklerServiceProvider`, `HecklerServer`, `HecklerException`, `HecklerAbilities`, `HecklerTriageAgent`), tables `heckler_*`, config `heckler.*`, abilities `heckler.reports.*`, commands `heckler:*`, the agent `heckler-triage`, the flow `heckler-sync-issue`, the channel `heckler.jira`, env vars `HECKLER_*`, routes under `api/heckler` (the suite's `api/{key}` prefix) and the MCP route `api/mcp/heckler`. The MCP tool names keep the domain word (`submit-feedback-tool`), and so do tracker-facing strings (the `feedback` label, the `feedback-key-` idempotency label), because those are read by people and models, not by the suite.

## Context

- **References:** references.md.
- **Visuals:** none. The Atrium widget and screens follow Atrium's module conventions (Tarmac and Polycart modules).
- **Product alignment:** the host app's parity sweep marks Feedback missing; the legacy app's `app/Domains/Feedback` is a requirements source only. Host specifics stay in the draft's host-glue.md.

## Standards

| Key | Why |
| --- | --- |
| architecture/dependencies | Requires Keystone, Keen, Cortex, Impex with plain `require`; switches each integration by `heckler.{integration}.enabled`; no Pennant, no Foundry, no `class_exists()`. |
| architecture/domain-modules | Five domains (Report, Attachment, Triage, Tracker, Sync), boundaries by ArchTest. |
| architecture/service-providers | `PackageServiceProvider`, publish tags, strict flags. |
| architecture/configuration | One banner-documented `config/heckler.php`, safe defaults, fail fast on bad enums and missing tracker keys. |
| architecture/container-bindings | `Tracker` behind a contract returning plain values; per-run search tool; per-call hooks (Octane). |
| architecture/naming | `{Verb}{Entity}Action`, `{Entity}Model`, `*ActionEvent`, `*-tool`. |
| architecture/public-api | Facade hooks and the tracker contract are the public seams; CHANGELOG. |
| actions/actions-events | Every action has the starting/finished event pair; Keen audits them. |
| actions/domain-guards | Rate, repeat and link guards; status guards; `ValidationException` keyed by field. |
| data/data-objects, data/value-objects | `SubmitReportData`, `ApproveReportData`; tracker values and `TriageDecision`. |
| errors/exceptions | `HecklerException` base; tracker exceptions wrap vendor errors. |
| http/routes, http/request-persist, http/authorization, http/resources | One route group from config, one-line controllers, policy through abilities, resources shared by every surface. |
| models/models, models/migrations, models/lifecycle-events, models/stored-identifiers | `ReportModel`, `AttachmentModel`, `Tables`, configured connection, `reference` as the public identity. |
| testing/test-layers, testing/arch-tests | Drivers on `Http::fake`, pipeline on fakes, signed webhook fixtures; ArchTest boundaries and requirement list. |
