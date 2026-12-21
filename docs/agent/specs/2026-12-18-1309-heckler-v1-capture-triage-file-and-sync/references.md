# References

Carried from the draft spec (revision 2). Read-only sibling packages under the packages workspace; the installed versions in this worktree's `vendor/` are what the build integrates with (Keystone 3.0.3, Keen 3.1.0, Cortex 3.2.0, Impex 3.0.2, laravel/ai 1.6, laravel/mcp 1.4).

## Suite templates for this build

- **Tarmac** (`../Tarmac`): the closest sibling. Provider shape, `Tables`, abilities, `Policy`, the MCP server and requests, Cortex agents with `afterResolving(AgentRegistry)`, Impex flows, the Atrium module (`atrium/`, `dist/atrium/`), the TypeScript client (`client/`), `tests/TestCase.php` (Passport keys, migrations), ArchTest and Parity.
- **Spotlight** (`../Spotlight`): `registerChannels()` into `impex.channels`, privacy, prune and forget.
- **Guardian, Polycart**: tooling (Pint, PHPStan, Pest, CI, hooks), Atrium modules.


## Mono: a source of requirements, `<legacy-app>`

Revision 2 treats the legacy app as a requirements source, not a compatibility contract. Below is what each file contributed, and what the package does instead.

| The legacy app | Requirement taken | Package (revision 2) |
|---|---|---|
| `Actions/SubmitFeedbackAction.php` | a public reference; dispatch after commit | `SubmitReportAction`, which persists, adds types, consent and attachments, and has abuse guards |
| `Actions/TriageFeedbackAction.php` | fence the report; provider and model from config | `TriageReportAction`, which sends **redacted** text with no identity |
| `Actions/FileFeedbackAction.php` | re-verify a duplicate; file new otherwise; a failed link is swallowed; name and email read at filing time | `FileReportAction`; identity outbound only under `include_reporter=identity` |
| `Data/TriageDecisionData.php` | the candidate-key guard, `asNew()` | `TriageDecision::fromAgent()`, plus enum validation |
| `Data/FeedbackSubmissionData.php` | "the queue payload is the only copy" (the gap D-1 fixes) | `ReportModel` |
| `Jobs/TriageFeedbackJob.php` | 3 tries, `[30, 120]` backoff; release on Retry-After; `failed()` logs the reference only | `TriageReportJob` + `FileReportJob`; a claim, not a cache marker; deferred, not `failed_jobs` |
| `Ai/FeedbackTriageAgent.php` | `#[LockedTools]`, `#[MaxSteps(6)]`, structured output, the untrusted-data prompt | `FeedbackTriageAgent`, with a broader schema (type, sentiment, priority, flag) |
| `Ai/Tools/SearchFeedbackIssues.php` | stateful per run, recording candidate keys | `SearchOpenIssuesTool` |
| `Contracts/JiraClientContract.php`, `Services/JiraClient.php` | project pinning; a prefix is not proof; OAuth via the gateway; `Cache::flexible` token; 401 refresh; 429; JQL sanitiser; no HTTP retry | `Tracker` contract (capability-based) + `JiraTracker` |
| `Support/Adf.php` | text nodes only, no empty nodes | `AdfRenderer`; plus `MarkdownRenderer` |
| `Mcp/Tools/SubmitFeedbackTool.php`, `Mcp/Requests/SubmitFeedbackMcpRequest.php` | receipt, not resolution; no act-as; a per-user rate limit; the server name | `submit-feedback-tool`. The reference is now returned, and the tool no longer hides when filing is off. |
| `Features/*` (PennantPlus) | three kill switches | config flags + `gateUsing()`; the feature classes stay in the host |
| `config.php` (ticket notes) | credential scoping, the gateway for scoped tokens | the `tracker` banner; host values in host-glue.md |
| `tests/Core/Feature/Feedback/` (`AdfTest` 2, `JiraClientTest` 15, `SubmitFeedbackToolTest` 6, `TriageFeedbackJobTest` 10) | regression cases | spec AC 92 |

Wiring, for host-glue: `app/Mcp/Toolset.php:208` (customer audience toolset, `/mcp/agent`) and `config/cortex.php:166` (`feedback-triage`).

## Suite packages, the packages workspace (read only)

- **Foundry** tracker prior art: `src/Domains/Tracker/{Contracts/Tracker.php, Services/JiraTracker.php, Services/NullTracker.php, Values/Issue.php, Listeners/SyncTracker.php}`. It uses REST v2, basic auth only, and Markdown-to-wiki `markup()`. See D-2.
- **Impex**: `README.md` "Channels" (inbound `signing_secret`, `signature_header`, `idempotency_header`, `flow`, `store_headers`, `body_policy`, `credentials.secrets` rotation, `StandardWebhooksValidator`) and "The ledger".
  - `src/Domains/Channel/Contracts/SignatureValidator.php` is the interface the package's validators implement.
  - `src/Domains/Channel/Support/HmacSha256Validator.php` compares bare hex and fails closed without a secret. The Jira and GitHub `sha256=` prefix is why the package ships its own validators.
  - `src/Domains/Message/Http/Controllers/ReceiveMessageController.php`: 202, the idempotency key, a paused flow.
- **Spotlight**: `src/Domains/Destination/Services/DestinationRegistry.php` (`registerChannels()` merges into `impex.channels`, leaving host-defined channels alone), plus the README sections "Privacy" and "Replay, prune and forget".
- **Keystone**: `Packages/Package.php` (`make()->label()->server()`, `flag()`), `Support/Surface.php`, `Mcp/*`, `Authorization/Abilities.php`, `Database/Tables.php`, `Testing/Arch.php`.
- **Tarmac**: `TarmacServiceProvider.php` (provider shape, `Keen::authorizeHistory`); `composer.json` (requires Impex and Passport; `extra.atrium`).
- **Dromedary**: `Domains/Analysis/Agents/AnalystAgent.php` (`#[LockedTools]`, `NAME`) and `AnalysisServiceProvider.php` (`afterResolving(AgentRegistry)`).
- **Cortex** `README.md`: "Concrete Agents" (`#[LockedTools]`: toolset overrides rejected, `tools_overridable: false`) and "Suite packages".
- **Keen** `README.md` (`AuditHooks::label/redact`); **PennantPlus** `README.md` (`FeatureGate`); **Atrium** `README.md` and `MODULES.md` (widgets are offered, never placed).

## Vendor docs (the tracker contract's design inputs)

- **Jira**: Cloud REST v3 (`/rest/api/3/search/jql`, issue, comment, issueLink, attachments); webhooks: https://developer.atlassian.com/cloud/jira/platform/webhooks/ (`secret`; `X-Hub-Signature: method=signature`; `X-Atlassian-Webhook-Identifier`, stable across retries; `X-Atlassian-Webhook-Retry`; up to 5 retries).
- **Linear**: GraphQL API (`issueCreate` with a client-supplied `id`, `searchIssues`, `issueRelationCreate`, `attachmentCreate`, workflow state `type`, customer requests); webhooks: https://linear.app/developers/webhooks (`Linear-Signature` hex HMAC-SHA256 over the raw body; `Linear-Delivery`; `webhookTimestamp` in milliseconds, within a minute; 3 retries).
- **GitHub Issues**: REST issues, comments, search (`repo:… is:issue is:open`), `state_reason` (`completed`, `not_planned`, `duplicate`); webhooks: https://docs.github.com/en/webhooks/using-webhooks/validating-webhook-deliveries (`X-Hub-Signature-256: sha256=…`, `X-GitHub-Delivery`).

To verify while implementing (not checked for this draft): Linear's rate-limit signalling (HTTP 429 versus a `RATELIMITED` GraphQL error) and whether `issueCreate(id:)` requires UUID v4 specifically; GitHub's secondary rate-limit headers.

## Standards and guidance cited in shape.md "Industry standards"

OWASP Top 10 for LLM Applications 2025; GDPR; OWASP Logging, File Upload cheat sheets; OWASP API Security Top 10 2023; RFC 6585, RFC 9110, RFC 8058; Standard Webhooks; WCAG 2.2.

## The host app (target app), `<host-app>`

- `docs/agent/product/parity/README.md` §3, `checklist.md` §10, `07-procurement-misc.md` "Feedback", `02-platform.md` (no customer audience MCP server yet; Pennant mechanism only).
- `composer.json`: Keystone, Keen, Cortex, PennantPlus, Guardian and Roster are installed. Impex is needed for sync (host-glue §1).
