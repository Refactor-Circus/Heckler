# Release Notes

## [Unreleased](https://github.com/Refactor-Circus/Heckler/commits/main)

The first release, to be tagged v0.1.0.

### Added

- Feedback reports: typed (`bug`, `idea`, `question`, `praise`, `other`, configurable), with the page, the surface, the MCP server, metadata, consent to be contacted and a public reference (`FR-…`). Per-user, per-organization, repeat and link guards on every surface, and an edge limiter on the API.
- An internal pipeline status and a derived public status, with an SLA `overdue` field and filter.
- Triage by the `heckler-triage` Cortex agent: type, sentiment, priority, spam and abuse flags, and duplicate or new against the tracker's open issues. It sees the redacted message only, has one read-only tool and cannot write; its answer is checked before use, and it falls back to untriaged when the model fails.
- Filing through a capability-based tracker contract, with a Jira Cloud driver (OAuth client credentials or basic auth, ADF bodies, an idempotency label, links, attachments, erasure edits) and a `null` driver for local-only use. Review mode is the default: an admin approves each report before it is filed. `Heckler::extendTracker()` adds drivers; `MarkdownRenderer` is ready for Linear and GitHub Issues.
- Two-way sync: Jira's admin webhooks, signed with a shared secret, received on an Impex channel (`heckler.jira`) and re-read from Jira, plus the `heckler:sync` reconcile.
- Redaction of secrets and personal data before the model and the tracker, optionally at rest; reporter pseudonyms keyed by `HECKLER_PSEUDONYM_KEY`.
- Attachments, off by default: sniffed types, size and dimension limits, EXIF stripping, a host scanner hook, and forwarding of clean files only.
- Notifications to reporters who consented, once per status, with a signed one-click unsubscribe (RFC 8058).
- Privacy commands: `heckler:prune`, `heckler:export` and `heckler:forget`, which also queues the redaction of Heckler's own text in the tracker. `heckler:retry` for deferred, failed and stuck reports.
- Heckler's history from Keen 4, served on its own surfaces: `GET {prefix}/history` (`Keen::historyRoutes('heckler')`) and `list-heckler-history-tool` (`Keen::historyTools('heckler')`), switched by `heckler.keen.history.routes` and `heckler.keen.history.mcp` (both on). Keen redacts the report text fields in entries about a report only (`redactFor(ReportModel::class, ...)`). Requires `refactor-circus/keen` `^4.0`.
- A JSON API and seven MCP tools, audited by Keen, with the abilities `heckler.reports.submit`, `heckler.reports.view-any`, `heckler.reports.manage` and `heckler.audit.view`.
- Host hooks on the `Heckler` facade: `gateUsing`, `organizationUsing`, `factsUsing`, `redactUsing`, `scanAttachmentsUsing`, `reportUrlUsing` and `notifyUsing`; test fakes `fakeTracker` and `fakeTriage`.
- An OpenAPI document, a generated TypeScript client (`@refactor-circus/heckler-client`) and an Atrium module (Feedback inbox, report screen and the `heckler.send` widget), built to WCAG 2.2 AA.
