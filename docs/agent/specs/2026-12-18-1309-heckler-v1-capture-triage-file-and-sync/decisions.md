# Decisions

Status of every entry: **decided during build, pending owner review**. The product owner delegated these choices for the build and asked that each take the draft's recommendation.

| # | Question (draft shape.md) | Decision | Consequence in this spec |
| --- | --- | --- | --- |
| Q-1 | The package name | **Heckler**: the audience shouting back at the ring. | `refactor-circus/heckler`, `RefactorCircus\Heckler`, key `heckler`. |
| Q-2 | Outbound filing as an Impex flow? | **No.** A plain queued job (`FileReportJob`). The row holds state; the review wait is a status. | Impex is used inbound only (AC 63–65, 85). |
| Q-3 | Default `filing.mode` | **`review`** (OWASP LLM06: human approval for actions with external effect). | AC 17, 18, 80. |
| Q-4 | Attachments in v1? | **Yes, behind `attachments.enabled`, off by default**, with a host scanner hook. | AC 8, 20, 31, 74. |
| Q-5 | Atrium shell-wide "Send feedback" action | Atrium's `integration.json` has no shell action slot (only navigation, widgets, settings, search sources, screens, hooks). **Ship the `heckler.send` widget, the Feedback nav item and the screens.** WCAG 3.2.6 is met by the host placing the widget consistently. | AC 86, 87. Follow-up for Atrium: a module-declared shell action. |
| Q-6 | Route questions to support? | **Inbox only, plus a host hook event.** A report whose type does not file fires `ReportKeptInInboxActionEvent` (reference, type) after triage; a host routes from it. No `routeUsing` hook. | AC 12a. |
| Q-7 | Erasure in the tracker | **Redact what Heckler wrote where the driver can edit, else record it.** Drivers that support `RedactsContent` replace the issue description Heckler created, or the comment it posted, with an erasure notice. The rest is listed for the host. | AC 46 (capability), 5 (`issue_comment_id`), 73. |
| Q-8 | Jira webhook type | **Admin-registered webhooks with a shared secret only** (`X-Hub-Signature`). OAuth 2.0 app webhooks (bearer JWT) are not supported in v1. | AC 64, README. |
| Q-9 | Linear customer requests | **Later**, as a Linear capability when that driver ships. | Out of scope. |
| Q-10 | The pseudonym key | **A dedicated `heckler.pseudonym_key`** (`HECKLER_PSEUDONYM_KEY`), so rotating `app.key` keeps pseudonyms stable. Missing while `include_reporter` is `pseudonymous`, a tracker write fails with an exception naming the env var. | AC 72, 80. |

## Other build decisions

- **Drivers.** v1 ships `jira` (Laravel HTTP client, ADF bodies) and `null`. The contract, capabilities and `MarkdownRenderer` are designed and tested for Linear and GitHub Issues (AC 46–52).
- **Agnostic.** Industry practice (OWASP Top 10 for LLM Applications 2025, OWASP API Security 2023, GDPR, WCAG 2.2 AA, RFC 8058) is the bar; the legacy app is a requirements source only.
- **Names.** The draft's `Feedback*` names become `Heckler*` (shape.md "Decisions"). Tool names and tracker-facing strings keep the word "feedback".

## Decisions taken by the build groups

Each group recorded the choices the spec left open in `build.md`, under "Decisions (decided during build, pending owner review)". They are part of this record and pending owner review like the table above. The ones with outward effect:

- **MCP route `mcp/heckler`**, not `api/mcp/heckler`: Keystone's ConfigShape (AC 81) requires `mcp/{key}`, as every suite package has it. The JSON API stays at `api/heckler`.
- **Schema additions** beyond AC 5: `message_hash` (repeat guard), `decision` json (the decision filing acts on, rewritten on approval), `notified_statuses` json (once-per-status notifications).
- **Resource field name:** every caller gets `public_status`; `view-any` also gets the internal `status`.
- **Filing claim:** `FileReportJob` claims by a conditional update on `attempts` and stays in `filing` across rate-limit releases; an infected attachment parks the report at `awaiting_review` (`last_error = attachment_infected`) because `flagged` is not reachable from `filing`.
- **Scan wait** re-queues a delayed copy of the job (60 s) instead of `release()`, so waiting does not spend `pipeline.tries`.
- **Rate limits inside triage:** laravel/ai turns tool exceptions into tool results, so the search tool keeps a rate limit and the triager rethrows it after the run.
- **Export and forget** take the reporter morph (`ReporterData`), so a deleted account can still be exported or erased.
- **Atrium type labels** come from `atrium.integrations.heckler.types` (Atrium `$config` cannot read nested maps); the inbox vs "My reports" view is chosen by probing `GET reports?all=1`.
