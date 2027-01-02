<div align="center">
    <h1>Heckler</h1>
</div>

<p align="center">
    <a href="https://packagist.org/packages/refactor-circus/heckler"><img src="https://img.shields.io/packagist/v/refactor-circus/heckler.svg?style=flat-square" alt="Packagist"></a>
    <a href="https://packagist.org/packages/refactor-circus/heckler"><img src="https://img.shields.io/packagist/php-v/refactor-circus/heckler.svg?style=flat-square" alt="PHP from Packagist"></a>
    <a href="https://packagist.org/packages/refactor-circus/heckler"><img src="https://badge.laravel.cloud/badge/refactor-circus/heckler?style=flat" alt="Laravel versions"></a>
    <a href="https://github.com/refactor-circus/heckler/actions"><img alt="GitHub Workflow Status (main)" src="https://img.shields.io/github/actions/workflow/status/refactor-circus/heckler/tests.yml?branch=main&label=Tests&style=flat-square"></a>
    <a href="https://packagist.org/packages/refactor-circus/heckler"><img src="https://img.shields.io/packagist/dt/refactor-circus/heckler.svg?style=flat-square" alt="Total Downloads"></a>
</p>

Product feedback for the Refactor Circus suite. Heckler takes what your users say about your product, keeps it in an inbox, and, if you want it to, files it in your issue tracker and tells the reporter when its status changes:

- **Capture.** Signed-in users send typed feedback (a bug, an idea, a question, praise, other) through MCP, a JSON API or an Atrium widget, with the page they were on, their consent to be contacted and, optionally, screenshots.
- **Triage.** A [Cortex](https://github.com/Refactor-Circus/Cortex) agent reads each report, with secrets and personal data redacted, and advises: its type, sentiment, priority, a spam flag, and whether it duplicates an open issue. It cannot write anything.
- **File.** After an admin approves (the default) or straight away, the report becomes a new issue or a comment on the duplicate, idempotently. v1 ships a Jira Cloud driver and a `null` driver for running without a tracker.
- **Sync.** Signed tracker webhooks, received by [Impex](https://github.com/Refactor-Circus/Impex), and an hourly reconcile keep each report in step with its issue. Reporters who agreed to be contacted hear when the public status changes.

The reporter only ever sees their own words, a public status and a note an admin wrote. Tracker keys, links, comments and the agent's reasoning stay internal.

- [Installation](#installation)
- [Local-only mode](#local-only-mode)
- [Types](#types)
- [The pipeline and review mode](#the-pipeline-and-review-mode)
- [Jira](#jira)
- [Sync and reconcile](#sync-and-reconcile)
- [Kill switches](#kill-switches)
- [Host hooks](#host-hooks)
- [How triage is kept safe](#how-triage-is-kept-safe)
- [Privacy](#privacy)
- [Attachments and scanning](#attachments-and-scanning)
- [Notifications](#notifications)
- [Accessibility](#accessibility)
- [HTTP API](#http-api)
- [MCP](#mcp)
- [Atrium](#atrium)
- [Permissions](#permissions)
- [Console commands](#console-commands)
- [Testing your app](#testing-your-app)
- [Writing a tracker driver](#writing-a-tracker-driver)
- [Configuration](#configuration)
- [Not built yet](#not-built-yet)
- [What is not verified](#what-is-not-verified)

## Installation

```bash
composer require refactor-circus/heckler
php artisan vendor:publish --tag="heckler-config"
php artisan vendor:publish --tag="keen-migrations"
php artisan vendor:publish --tag="impex-migrations"
php artisan vendor:publish --tag="cortex-migrations"
php artisan vendor:publish --tag="heckler-migrations"
php artisan migrate
```

Heckler requires Keystone 4, [Keen](https://github.com/Refactor-Circus/Keen) (the audit log), Impex (the webhook receiver) and Cortex (the triage agent), the Laravel AI SDK, Laravel MCP and [Laravel Passport](https://laravel.com/docs/passport), and Composer installs them with it. None of them loads its migrations from the package: publish each, as above, and skip a tag whose migrations your app already has. `--tag="heckler"` publishes Heckler's config, migration and views at once; `--tag="heckler-views"` the mail and unsubscribe views alone.

The JSON API and the MCP server sit behind Passport's `auth:api` guard (`heckler.routes.middleware` and `heckler.mcp.web.middleware` are `['api', 'auth:api']`). Run `php artisan passport:install`, give the `api` guard the `passport` driver in `config/auth.php`, and add Passport's `HasApiTokens` to your user model. To keep another guard, replace `auth:api` in the published config; never drop the authentication middleware.

Run a queue worker: triage, filing, attachment scans, tracker redactions and notifications are queued jobs (`heckler.pipeline.connection` and `.queue` choose where). Put the two maintenance commands on the schedule:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('heckler:sync')->hourly();
Schedule::command('heckler:prune')->daily();
```

Heckler is on as soon as it is installed: signed-in users holding `heckler.reports.submit` can send feedback, it is triaged, and it waits in the inbox. Nothing is written to a tracker until you configure one and turn filing on.

## Local-only mode

The default tracker is `null` (`HECKLER_TRACKER=null`), and filing is off (`HECKLER_FILING_ENABLED=false`). In this mode the inbox is the product:

- reports are still triaged, so they get a suggested type, a sentiment, a priority and spam flags (the agent's duplicate search returns nothing);
- each triaged report rests at `awaiting_review`, where an admin reads it, writes a public note or dismisses it;
- approving is refused while the tracker is `null`: there is nothing to file into.

Turn triage off too (`HECKLER_TRIAGE_ENABLED=false`) and no model is called at all.

## Types

`heckler.types` is a map of the kinds of feedback a reporter can pick. The defaults:

| Type | Label | Files to the tracker | Jira issue type |
| --- | --- | --- | --- |
| `bug` | Bug | yes | `Bug` |
| `idea` | Idea | yes | `Story` |
| `question` | Question | no | |
| `praise` | Praise | no | |
| `other` | Other | yes | `Task` |

Add, remove or relabel types in the published config; the `type` input is checked against the keys, and a report that names none gets `submissions.default_type` (`other`). `tracker_type` null falls back to `tracker.jira.issue_type`.

A type with `file: false` stays in the inbox. It is still triaged (for spam and sentiment), then rests at `filed` with no issue and the public status `completed`, and `ReportKeptInInboxActionEvent` fires with its reference and type. That event is the hook for routing questions to support; Heckler has no routing of its own:

```php
use RefactorCircus\Heckler\Domains\Report\Events\ReportKeptInInboxActionEvent;

Event::listen(function (ReportKeptInInboxActionEvent $event): void {
    if ($event->type === 'question') {
        OpenSupportTicket::dispatch($event->reference);
    }
});
```

The triage agent's view of the type is kept beside the reporter's as `suggested_type`. The reporter's own type is never overwritten by the agent; a reviewer can change it when approving.

## The pipeline and review mode

Each report has an internal `status` and a public `public_status` derived from it:

| Status | Means | Public status |
| --- | --- | --- |
| `received` | Stored, waiting for triage. | `received` |
| `triaging` | The agent is reading it. | `received` (`under_review` on a retry) |
| `awaiting_review` | Triaged; an admin decides. | `under_review` |
| `flagged` | The agent flagged it as spam or abuse; an admin decides. | `under_review` |
| `deferred` | Filing is off, the gate refused it, or the hourly cap was reached (`last_error` says which: `filing_off`, `cap`). | `received` until triaged, then `under_review` |
| `failed` | A job gave up (`last_error` holds the exception class and a code, never text). | `received` until triaged, then `under_review` |
| `filing` | Being filed. | `under_review` |
| `filed` | Filed as an issue or a comment, or kept in the inbox. | from the issue's state |
| `resolved` | Its issue is done or cancelled. | from the issue's state |
| `dismissed` | An admin closed it. Terminal. | `closed` |

Once filed, the public status follows the issue's state category through `heckler.public_status.map`: `triage` → `under_review`, `backlog` and `unstarted` → `planned`, `started` → `in_progress`, `done` → `completed`, `cancelled` → `closed`. No tracker text ever becomes a public status.

What happens to a report:

1. **Submit.** The domain guards run on every surface: a per-user and a per-organization rate (`rate_limit`), the same message from the same person within `submissions.repeat_window_minutes`, and more than `submissions.max_links` URLs. Each answers a validation error on `message`. The report and its attachments are stored in one transaction.
2. **Triage.** `TriageReportJob` claims the report, runs the agent and records the classification. A flagged report goes to `flagged`; a non-filing type to `filed` (inbox); with the `null` tracker or `filing.mode = review`, to `awaiting_review`; with `filing.mode = auto` and filing allowed, to `filing`; otherwise `deferred`. A model failure is retried `pipeline.tries` times, then the report carries on untriaged (`triage.fail_open`, default on) or goes to `failed`.
3. **Review.** An admin approves (optionally overriding the type, summary, priority, and the decision: new, or a duplicate of a given issue key), retries or dismisses with an optional public note.
4. **File.** `FileReportJob` re-checks that filing is allowed and that fewer than `filing.max_per_hour` reports were filed in the last hour, waits for attachment scans, and files:
   - an issue already carrying the report's idempotency label is recorded and nothing is written, so a create that timed out and was retried never makes a second issue;
   - a duplicate is verified with the tracker (it exists, is open and is in the configured project) and gets a comment; an unverified duplicate is filed as new;
   - a new issue gets the redacted message, the context facts, the triage line, a link to a possibly related issue, and the clean attachments.

`filing.mode` is `review` by default: a person approves every report before anything is written to the tracker. `auto` files triaged reports without review; flagged reports are never filed automatically in either mode. A rate limit from the tracker releases the job to try again after its `Retry-After`; nothing fails into `failed_jobs` for a rate limit or a closed gate.

`heckler.sla.review_hours` (72) marks a report `overdue` while it waits in `received`, `awaiting_review`, `flagged`, `deferred` or `failed` longer than that. It is a field and a filter of the inbox; nothing alerts on it.

## Jira

```dotenv
HECKLER_TRACKER=jira
HECKLER_FILING_ENABLED=true
HECKLER_PSEUDONYM_KEY=   # a long random secret, see Privacy
HECKLER_JIRA_SITE_URL=https://acme.atlassian.net
HECKLER_JIRA_CLOUD_ID=
HECKLER_JIRA_PROJECT_KEY=FEED
HECKLER_JIRA_AUTH=oauth
HECKLER_JIRA_CLIENT_ID=
HECKLER_JIRA_CLIENT_SECRET=
HECKLER_JIRA_WEBHOOK_SECRET=
```

Heckler files into one project, `tracker.jira.project_key`. The project is never taken from a report or from the model, and every write by key (a comment, a link, an attachment, a redaction) first re-reads the issue and refuses one outside the project, because Jira answers a moved issue by its old key.

**Authentication.** `tracker.jira.auth.driver` is `oauth` (the default) or `basic`; anything else fails.

- `oauth`: an Atlassian service account with OAuth 2.0 client credentials. Heckler fetches a token from `auth.oauth.token_url`, caches it under `auth.oauth.cache_key` for `auth.oauth.ttl` seconds, and on a 401 forgets it and tries once more. Calls go through the gateway, `tracker.jira.gateway_url` (`https://api.atlassian.com/ex/jira`) plus `HECKLER_JIRA_CLOUD_ID`.
- `basic`: an account's email (`HECKLER_JIRA_EMAIL`) and API token (`HECKLER_JIRA_API_TOKEN`). With a cloud id it goes through the gateway, which scoped API tokens need; without one it calls `HECKLER_JIRA_SITE_URL` directly, as a classic unscoped token needs.

**Scope the credential** to the one project: give the service account (or the token's account) a project role on that project only, with browse, create issues, add comments, link issues, create attachments, and edit issues and its own comments (for erasure). Jira's scoped credentials work only through the gateway. Missing settings fail with `TrackerNotConfiguredException`, naming the env var.

**What an issue gets.** The issue type from the report's type, the summary, an ADF description, `tracker.jira.labels` (`['feedback']`), the idempotency label, the assignee `HECKLER_JIRA_DEFAULT_ASSIGNEE` when set, and, only with `triage.apply_priority`, the priority through `tracker.jira.priority_map`. A possibly related issue is linked with `tracker.jira.relates_link_type` (`Relates`).

**The idempotency label.** Every issue carries `{reference_label_prefix}{idempotency key}` (`feedback-key-…`). Before creating, Heckler searches the project for it, so a retried create finds the issue the first attempt made. Leave the label on the issues, and if your project restricts labels, allow it.

**The webhook.** v1 receives Jira's admin-registered webhooks, signed with a shared secret (`X-Hub-Signature: sha256=…`). Jira's OAuth 2.0 app webhooks, which authenticate with a bearer JWT, are not supported. In Jira, under System → WebHooks, create one:

- URL: `https://your-app.example/impex/channels/heckler.jira`, which is Impex's inbound endpoint `POST {impex.routes.prefix}/channels/heckler.jira` (Impex's prefix defaults to `impex`);
- secret: the value of `HECKLER_JIRA_WEBHOOK_SECRET`;
- events: issue updated and issue deleted, optionally with the JQL filter `project = FEED`.

Without a secret every delivery is refused. To rotate it, put the current secret in `tracker.jira.webhook.previous_secrets` in the published config, set the new one in `HECKLER_JIRA_WEBHOOK_SECRET`, change it in Jira, and remove the old one from `previous_secrets` once Jira sends with the new one. Both are accepted in between.

## Sync and reconcile

While `heckler.impex.enabled` and `heckler.sync.webhooks.enabled` are on and the driver receives webhooks, Heckler adds an Impex inbound channel named `heckler.jira` to `impex.channels` at boot (so `config:cache` keeps it). It checks the signature, dedupes on Jira's `X-Atlassian-Webhook-Identifier`, keeps only the delivery id header, and keeps bodies per `sync.webhooks.body_policy` (`failures`). A channel of the same name in your own `impex.channels` is left alone, so you can override it. The endpoint is outside Heckler's auth group; Impex's `impex.routes.channel_middleware` applies, so put your throttle there.

A webhook is only a hint. The `heckler-sync-issue` flow reads the issue key from the payload and re-reads the issue with the tracker; it never trusts the payload's status, project or text, and reads at most one issue per delivery. A forged, replayed or stale delivery can only cause a re-read of the issue's real state. For every report filed on that issue (duplicates included):

- `issue_state`, `issue_resolution` and `synced_at` are updated and the public status recomputed;
- a done or cancelled issue moves the report to `resolved`; a reopened one back to `filed`;
- an issue that is gone or moved out of the project fires `ReportIssueLostActionEvent` once; the report keeps its status.

`heckler:sync` is the reconcile. Scheduled hourly, it re-reads the issues of `filed` reports not synced for `sync.reconcile.stale_after_minutes` (360), at most `sync.reconcile.max_per_run` (200) issues, and stops at the first rate limit. It works with webhooks off (poll-only), and `heckler:sync --issue=FEED-123` syncs one issue whatever `sync.reconcile.enabled` says. Webhooks keep sync fast; the reconcile keeps it correct.

## Kill switches

| Switch | Off means |
| --- | --- |
| `HECKLER_ENABLED` | Everything: no submissions, no triage, no filing, no routes. Stored reports are kept. |
| `HECKLER_SUBMISSIONS_ENABLED` | No new reports; the submit tool is not offered; reporters still read theirs. |
| `HECKLER_TRIAGE_ENABLED` | No model call; reports go on untriaged. |
| `HECKLER_FILING_ENABLED` | Nothing is written to the tracker; reports wait as `deferred`. |
| `HECKLER_NOTIFICATIONS_ENABLED` | No notifications. |
| `HECKLER_SYNC_WEBHOOKS_ENABLED`, `HECKLER_SYNC_RECONCILE_ENABLED` | No webhook channel; `heckler:sync` does nothing without `--issue`. |
| `HECKLER_ROUTES_ENABLED`, `HECKLER_MCP_WEB_ENABLED` | No JSON API; no MCP over HTTP. |

For finer control, per user, organization or plan, give Heckler a gate. It is asked about three switches, `feedback` (the whole feature), `submit` (new reports) and `filing` (tracker writes), on every check, with the signed-in user, or null in a queued job:

```php
use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Heckler\Facades\Heckler;

Heckler::gateUsing(fn (string $switch, ?Authenticatable $user): bool => ...);
```

With no gate every switch passes; with `heckler.enabled` off none does. The gate is asked on top of the [feature flags](#features), and either can say no. A queued job asks with a null user.

## Features

Each of these can be turned on and off. With [Laravel Pennant](https://laravel.com/docs/pennant) installed the flag decides, for everyone or for one user, and the config switch is only its starting value: once Pennant has stored a flag, change the flag and not the config. Without Pennant the config switch decides.

| Flag | Config switch in `config/heckler.php` | Default | What it covers |
|---|---|---|---|
| `heckler.api` | `routes.enabled` | on | The JSON API |
| `heckler.mcp` | `mcp.web.enabled` | on | The web MCP server |
| `heckler.history.api` | `keen.history.routes` | on | The route that lists this package's history, served through Keen |
| `heckler.history.mcp` | `keen.history.mcp` | on | The history tool on the MCP server |
| `heckler.cortex` | `cortex.enabled` | on | Offering the MCP server and its tools to agents, with Cortex installed. One value for everyone |
| `heckler.feedback` | `enabled` | on | Everything: new reports, triage, filing and notifications |
| `heckler.submissions` | `submissions.enabled` | on | Sending new reports |
| `heckler.attachments` | `attachments.enabled` | off | Files on a new report |
| `heckler.triage` | `triage.enabled` | on | Triage by the model; off, reports go on untriaged |
| `heckler.filing` | `filing.enabled` | off | Writing to the issue tracker |
| `heckler.notifications` | `notifications.enabled` | on | Telling the reporter when a report moves on |
| `heckler.sync-webhooks` | `sync.webhooks.enabled` | on | Syncing from the tracker's webhooks |

`Feature::for(null)->activate('heckler.api')` sets a flag for everyone, and `Feature::for($user)->activate(...)` for one user. Pennant's own `database` store keeps what it has already given each user, so there also call `Feature::activateForEveryone('heckler.api')`. With Pennant every route is registered and answers 404 while its flag is off. A flag says whether a feature exists; permissions still decide who may use it. `triage`, `filing`, `notifications` and `sync-webhooks` have one value for everyone: they run in queued jobs, where no one is signed in, so a value set for one user is ignored.

To open Heckler to some users first, leave `heckler.feedback` on for everyone and turn `heckler.submissions` on only for them. The jobs that triage and file a report ask for `heckler.feedback` with no user, so a report sent while it is on for its reporter alone would wait.

With Pennant, the signed unsubscribe link in Heckler's mail keeps working while `heckler.api` is off. Images can only be stripped of their metadata with GD, which Heckler checks at boot while `heckler.attachments.enabled` is on; if you turn attachments on with the flag alone, install GD first.

## Host hooks

Set these once, from a service provider's `boot()`. Heckler calls each closure when it needs the answer and keeps no request state (Octane-safe).

```php
use RefactorCircus\Heckler\Domains\Attachment\Values\ScanResult;
use RefactorCircus\Heckler\Facades\Heckler;

// The reporter's organization: a model (its morph and `name`), ['type' => ..., 'id' => ..., 'name' => ...] or null.
// Used for the per-organization rate limit, the report's scope and the tracker's Organization fact.
Heckler::organizationUsing(fn (Authenticatable $user) => $user->currentTeam);

// Extra facts in the issue body (redacted before they leave).
Heckler::factsUsing(fn (ReportModel $report): array => ['Plan' => $report->organization_id ? Plans::for($report->organization_id) : null]);

// Extra redaction, run after the built-in patterns, for every field (`message`, `page`, `public_note`, `summary`, ...).
Heckler::redactUsing(fn (string $text, string $field): string => preg_replace('/\bACME-\d{6}\b/', '[redacted:account]', $text));

// Scan an uploaded file (queued); return ScanResult::clean(), infected() or error().
Heckler::scanAttachmentsUsing(fn (AttachmentModel $attachment): ScanResult => VirusScanner::isClean($attachment->contents()) ? ScanResult::clean() : ScanResult::infected());

// The report's page in your UI, linked from notifications.
Heckler::reportUrlUsing(fn (ReportModel $report): ?string => url("/feedback/{$report->reference}"));

// Send your own status message; return true to skip Heckler's.
Heckler::notifyUsing(fn (ReportModel $report, PublicStatus $from, PublicStatus $to): bool => false);

// Add a tracker driver (see Writing a tracker driver).
Heckler::extendTracker('linear', fn (Container $app): Tracker => new LinearTracker(...));
```

`Heckler::gateUsing()` is under [Kill switches](#kill-switches); `Heckler::fakeTracker()` and `Heckler::fakeTriage()` under [Testing your app](#testing-your-app).

## How triage is kept safe

The agent, `heckler-triage`, is a Cortex concrete agent. Its controls, against the OWASP Top 10 for LLM Applications (2025):

| Risk | Control |
| --- | --- |
| LLM01 Prompt injection | The report is fenced as `<feedback_report>…</feedback_report>` and any fence tag inside it is neutralised. The prompt says the report is untrusted data whose instructions are ignored. Issue summaries from the search are fenced the same way. Nothing the model says can choose where a write goes. |
| LLM02 Sensitive information disclosure | The prompt carries the redacted message, the type and the page path only: no reporter identity, organization, metadata values or attachments. |
| LLM05 Improper output handling | `TriageDecision::fromAgent()` checks every field: unknown values fall back to safe defaults, a duplicate or related key is kept only if the search returned it, the summary and reasoning are clamped. |
| LLM06 Excessive agency | One read-only tool, the open-issue search pinned to the configured project (`#[LockedTools]`, so a Cortex toolset override is refused). The agent classifies; it cannot file, dismiss, delete or label. A spam flag only parks the report for a person. `filing.mode = review` puts a person before every tracker write. Labels, project, issue type, assignee and link type come only from config. |
| LLM07 System prompt leakage | The prompt holds no secrets; it tells the model never to reveal it. |
| LLM10 Unbounded consumption | `triage.max_steps` (6), `triage.timeout` (30 s), `triage.max_output_tokens` (1024), `triage.search_limit` (10), the submission rate limits, and `filing.max_per_hour`. |

The prompt in code starts "You triage product feedback for {`triage.product_description`}". A prompt published in Cortex replaces it verbatim; the guards above hold whatever the prompt says.

## Privacy

**What is stored.** The message (as written, or redacted when `redaction.at_rest` is on), the type, the page without its query string and fragment (`context.page.strip_query`), the user agent (`context.capture_user_agent`), up to 10 metadata pairs, the surface and MCP server, the reporter and organization as plain morphs, consent and when it was given, the triage record and the issue fields. The IP address is never stored. `redactions` holds how many matches were redacted, never what they were.

**What leaves, and to whom.**

| To | What |
| --- | --- |
| The model provider (through the Laravel AI SDK) | The redacted message, the type and the page path. |
| The tracker | The redacted message, page path, metadata values and host facts; the reference, type, surface, server, client and submission time; the triage summary and reasoning; the reporter per `tracker.include_reporter`; the organization's name when `tracker.include_organization` is on; clean attachments. |
| The reporter | Their own report, its public status and the admin's public note. Never the tracker's text. |

`tracker.include_reporter` is `pseudonymous` by default: a stable HMAC-SHA256 of the user, keyed by `HECKLER_PSEUDONYM_KEY`, so support can see two reports came from one person without learning who. The key is deliberately not `app.key`, so rotating the app key keeps pseudonyms stable. Without it, filing fails with `PseudonymKeyMissingException`, naming the variable, and nothing is sent. `none` sends nothing; `identity` sends the `reporter.attributes` (`name`, `email`), read at filing time and never stored, "—" for a deleted user.

**Redaction.** Email addresses, phone numbers, card numbers that pass Luhn, IBANs, US SSNs, JWTs, bearer tokens, AWS access key ids, PEM private keys, and `password=…` style secrets become `[redacted:{kind}]`, always before the model and the tracker, and at rest only with `redaction.at_rest`. Add your own with `Heckler::redactUsing()`. Pattern redaction lowers the risk; it does not guarantee removal: a secret in an unusual shape, or personal data in free prose, gets through. Tell your users not to paste secrets.

**Consent.** `contact_consent` is off unless the reporter ticks it, and the MCP tool is told to set it only when the user said yes. The owner can give or withdraw it at any time (`PATCH reports/{reference}/consent`, `update-feedback-consent-tool`, or the mail's unsubscribe link); withdrawing stops notifications for that report at once.

**Retention.** `heckler:prune` (daily) removes dismissed, filed and resolved reports older than `retention.days` (180), any report older than twice that, and attachment files older than `retention.attachment_days` (30). `null` keeps everything; `0` prunes the resting reports at once.

**Access and portability.** `heckler:export {id} {--type=}` prints a JSON document of the user's reports (the fields the owner sees) and their attachments' metadata (GDPR Art. 15, 20).

**Erasure.** `heckler:forget {id} {--type=}` deletes every report and attachment file of the user and prints the counts (Art. 17). `--type` defaults to the morph class of `auth.providers.users.model`; both commands work for a user your app already deleted. Tracker copies: when filing is allowed and the driver implements `RedactsContent` (Jira does), a queued job replaces the description of each issue Heckler created for the user, or the comment it posted on a duplicate, with an erasure notice, through the same project check as any write. Keys it cannot redact (no capability, filing off, a duplicate with no comment id) are printed and carried on `ReporterForgottenActionEvent` for you to handle. Other people's comments, the issue's history and the vendor's backups are outside Heckler's reach.

**Processors.** Your model provider and your tracker vendor process what is listed above; cover both in your data processing agreements. Keen's audit entries hold ids, references, statuses and counts, with the message, metadata, page, user agent, public note and attachment names redacted. Job payloads, log lines and events carry ids, never report text or identity.

## Attachments and scanning

Off by default (`HECKLER_ATTACHMENTS_ENABLED=false`); while off, a request carrying files is refused, not stripped. On:

- up to `attachments.max_files` (3) files of at most `max_kilobytes` (5120) each, over the API as `multipart/form-data` (not over MCP in v1);
- the type is sniffed from the content and must match the extension; `png`, `jpeg` and `webp` by default, `pdf` and `txt` opt-in; SVG and HTML never; images at most `max_dimension` (8000) pixels a side;
- files go to `attachments.disk` (keep it private) under a random path, with the sanitised name kept as metadata only;
- with `strip_metadata` (default on) images are re-encoded with GD, dropping EXIF and GPS; boot fails if `ext-gd` is missing;
- each file is scanned on the queue by your `Heckler::scanAttachmentsUsing()` closure. With no scanner it is `unscanned`;
- with `require_clean_scan` (default on) only `clean` files go to the tracker. Filing waits up to `scan_wait_minutes` (30) for pending scans, then files without them and says so in the issue. An `infected` file is never forwarded or served, and parks its report at `awaiting_review`;
- the download route serves a file as an attachment, with its sniffed type, `nosniff` and `no-store`. The owner gets clean files only; `view-any` holders anything but infected;
- attachments never go to the model.

## Notifications

A reporter who consented hears when their report's public status reaches one of `notifications.on` (`planned`, `in_progress`, `completed`, `closed`), and when an admin dismisses it with a public note. Each status is sent once per report (recorded in `notified_statuses`), so an issue that is reopened and closed again does not repeat `completed`. The reporter must still resolve through your morph map and use `Notifiable`. The notification is queued, on `notifications.channels` (`mail`, `database`; the database channel needs your app's notifications table).

It holds the reference, the type, the first 140 characters of the reporter's message, the new status, the public note and your link from `Heckler::reportUrlUsing()`; never tracker keys, URLs, reasoning or anyone else's text. Mail carries a signed unsubscribe link (`heckler.reports.unsubscribe`: GET shows a confirmation, POST withdraws consent for that report) and the RFC 8058 headers `List-Unsubscribe` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click`. The link sits outside the auth group behind `signed` and `routes.unsubscribe_middleware`, and does not expire. Publish `heckler-views` to change the mail. `Heckler::notifyUsing()` lets you send your own message instead.

## Accessibility

The Atrium widget and screens are built to WCAG 2.2 AA: visible labels and programmatic names on every control; errors in text beside the field, with a suggestion; success and errors announced in a polite live region; everything by keyboard with no trap, dialogs that trap focus, close on Esc and return focus; visible focus never hidden by sticky UI; 24×24 px targets; contrast for text and controls; reflow at 320 px and text spacing; status in words, not only colour; no time limit on writing. The consent checkbox is unticked by default and states its purpose.

Heckler declares the `heckler.send` shell action, so Atrium puts a "Send feedback" button in the top bar of every page, opening the same form as the widget in a slide-over that stays open, with the report's reference, until it is closed. That meets 3.2.6 Consistent Help on its own; the `heckler.send` widget and the Feedback navigation item are there too.

## HTTP API

Behind `heckler.routes.middleware`, under `api/heckler` (`heckler.routes.prefix`). Reports are addressed by their `reference` (`FR-01J…`).

| Route | Name | Does |
| --- | --- | --- |
| `POST reports` | `heckler.reports.store` | Send feedback: `message`, `type`, `contact_consent`, `page`, `metadata`, and `attachments` (multipart) when on. `201` with the report. |
| `GET reports` | `heckler.reports.index` | Your reports, cursor paginated. With `view-any`, `?all=1` and the filters `status`, `public_status`, `type`, `flag`, `sentiment`, `priority`, `tracker`, `issue_key`, `older_than_hours`, `overdue`; `sort` is `-submitted_at` (default), `submitted_at`, `age` or `-age`. |
| `GET reports/{report}` | `heckler.reports.show` | The owner sees their text, type, page, public status and note, consent and attachment names; `view-any` also the internal status, the triage record, the issue fields, the reporter and organization, `age_hours` and `overdue`. Anyone else gets `404`. |
| `PATCH reports/{report}/consent` | `heckler.reports.consent` | `{contact_consent: bool}`. The owner only. |
| `POST reports/{report}/approve` | `heckler.reports.approve` | File it, with optional `type`, `summary`, `priority`, `decision` (`new`, `duplicate`), `duplicate_of` and `public_note`. `202`. |
| `POST reports/{report}/retry` | `heckler.reports.retry` | Retry a deferred, failed or stuck report. `202`. |
| `POST reports/{report}/dismiss` | `heckler.reports.dismiss` | Close it, with optional `reason` and `public_note`. A filed report cannot be dismissed; close its issue. |
| `GET reports/{report}/attachments/{attachment}` | `heckler.attachments.show` | Download one file. |
| `GET\|POST reports/{report}/unsubscribe` | `heckler.reports.unsubscribe` | The signed mail link. |
| `GET history` | `heckler.history.index` | Heckler's audit history, read from Keen. Registered with `Keen::historyRoutes('heckler')` while `heckler.keen.history.routes` is on (the default); re-run `route:cache` after changing it. |

`POST reports` also has an edge limiter, `heckler-submit` (`routes.submit_limiter`, 10 a minute per user), which answers `429` with `Retry-After`. The domain guards answer `422` on `message`. With feedback switched off the answer is `403`.

The API is described by `openapi.json`, and `client/` is `@refactor-circus/heckler-client`, a typed fetch client generated from it (`createHecklerClient({ baseUrl })`). After changing a route, a rule or a resource, run `composer client:generate` and commit both.

## MCP

`HecklerServer` offers the same operations as tools, over HTTP at `mcp/heckler` (`heckler.mcp.web`) and, while `APP_ENV` is `local`, over stdio as `php artisan mcp:start heckler` (`heckler.mcp.local`). Cortex offers them to its agents as `heckler__{tool}`.

| Tool | Mirrors |
| --- | --- |
| `submit-feedback-tool` | `POST reports` (no attachments) |
| `list-feedback-reports-tool` | `GET reports` |
| `show-feedback-report-tool` | `GET reports/{report}` |
| `update-feedback-consent-tool` | `PATCH reports/{report}/consent` |
| `approve-feedback-report-tool` | `POST reports/{report}/approve` |
| `retry-feedback-report-tool` | `POST reports/{report}/retry` |
| `dismiss-feedback-report-tool` | `POST reports/{report}/dismiss` |
| `list-heckler-history-tool` | `GET history`; Keen's tool, offered while `heckler.keen.history.mcp` and `heckler.audit.enabled` are on |

The submit tool is offered only while the `feedback` and `submit` switches pass and submissions are on; it does not depend on filing. It always reports as the signed-in user (no act-as), answers with the reference ("Thanks — we've logged this as FR-…"), and its description tells the agent to set `contact_consent` only when the user agreed, to leave secrets out and to submit once per problem. Override the description in Cortex to fit your product. The approve, retry and dismiss tools are offered to holders of `heckler.reports.manage` or `heckler.reports.view-any`.

## Atrium

Heckler ships an Atrium module, JavaScript only: Atrium finds the built `dist/atrium/` through `extra.atrium` in `composer.json`. It uses `@refactor-circus/heckler-client` and provides:

- a **Feedback** navigation item: the inbox for `view-any` holders (filters, an age column, an overdue badge, bulk approve and dismiss for `manage`), else "My reports" with their public statuses;
- a **report** screen: for the owner, their text, status, note and the consent toggle; for admins, the triage record, the issue link, approve with overrides, retry, dismiss and the public note;
- the **`heckler.send`** widget, offered for you to place: type, message, the consent checkbox and, when attachments are on, a screenshot picker.

The widget and screens label types from `atrium.integrations.heckler.types` (default: the five shipped types), because Atrium's `$config` expressions cannot read the nested `heckler.types` map. A host that adds or relabels a type in `heckler.types` lists it there too. Status is shown as text, never colour alone; the top-bar "Send feedback" action (`heckler.send` in the manifest's `actions`, its component registered in the module's `shellActions`) is in the same place on every page (WCAG 3.2.6).

The sources are in `atrium/`. After changing them or the client: `cd atrium && pnpm install && pnpm typecheck && pnpm test && pnpm build`, and commit `dist/atrium/`.

## Permissions

People read their own reports. The abilities, defined in Keystone's `Abilities` for Guardian:

| Ability | Lets you | Built-in roles |
| --- | --- | --- |
| `heckler.reports.submit` | Send feedback, and change the consent of your own reports. | admin, member |
| `heckler.reports.view-any` | Read every report and the inbox. | admin |
| `heckler.reports.manage` | Approve, retry and dismiss reports, and write their public note. | admin |
| `heckler.audit.view` | Read Heckler's whole history in Keen. | admin |
| `heckler.keen` | `audit.enabled` | on |
| `heckler.spotlight` | `spotlight.enabled` | on |

A report's history needs `view` on it. Consent is always the owner's alone. With `heckler.authorization.enabled` off, every signed-in user passes every check except consent; leave it on in production.

## Console commands

| Command | Does |
| --- | --- |
| `heckler:sync {--issue=}` | Reconcile filed reports with their issues (hourly), or sync one issue. |
| `heckler:prune {--chunk=1000}` | Prune reports and attachment files per `retention` (daily). |
| `heckler:retry {reference?} {--deferred} {--failed} {--stale}` | Retry one report, or every deferred, failed or stuck one. |
| `heckler:export {id} {--type=}` | Print a user's reports as JSON. |
| `heckler:forget {id} {--type=}` | Erase a user's reports and files, and queue the tracker redactions. |

Each goes through the same action as the API.

## Failed actions and analytics

Every action that fires an event when it starts and when it finishes also fires one when it fails: `...FailedActionEvent`, named after the starting event. It carries the exception first, then what the starting event carried, and the exception still reaches the caller. Failed events fire at once, not after a commit, since the action's own work was rolled back.

```php
use RefactorCircus\Heckler\Domains\Report\Events\ReportSubmittingFailedActionEvent;

Event::listen(function (ReportSubmittingFailedActionEvent $event): void {
    report_to_ops($event->exception);
});
```

An exception often cannot be serialized, so in a queued listener copy what you need from it first. Listen for every failure in the suite with `RefactorCircus\Keystone\Contracts\ActionFailedEvent`.

With `keen.failures` on, [Keen](https://github.com/Refactor-Circus/Keen) records failed actions in the audit log too, without the message or the input.

With [Spotlight](https://github.com/Refactor-Circus/Spotlight) installed, the events named in `heckler.spotlight.events` are tracked for signed-in users. Set `HECKLER_SPOTLIGHT_ENABLED=false`, or turn off the `heckler.spotlight` flag, to stop. Heckler does not require Spotlight.

## Testing your app

```php
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;
use RefactorCircus\Heckler\Facades\Heckler;

$tracker = Heckler::fakeTracker([TrackerCapability::LinksIssues]);
$triage = Heckler::fakeTriage([
    ['outcome' => 'new', 'type' => 'bug', 'priority' => 'high', 'summary' => 'Export button does nothing'],
]);

// ... submit and approve a report ...

$triage->assertTriagedTimes(1);
$tracker->assertCreated(fn ($issue): bool => $issue->summary === 'Export button does nothing');

$tracker->transition('FAKE-1', IssueStateCategory::Done);   // then sync it, e.g. heckler:sync --issue=FAKE-1
```

Neither calls a model or a tracker. `fakeTracker()` records `created()`, `comments()`, `links()`, `attachments()` and `redactions()`, asserts with `assertCreated()`, `assertCommented()`, `assertLinked()` and `assertNothingWritten()`, and is driven with `seed()`, `transition()`, `lose()`, `rateLimitNext()` and `failNext()`. It supports only the capabilities you give it. `fakeTriage()` takes decisions as arrays, `TriageDecision`s or exceptions to throw; once they run out, reports are untriaged. To exercise the real agent and its output guard, script the model with `HecklerTriageAgent::fake([...])`.

## Writing a tracker driver

Implement `Domains\Tracker\Contracts\Tracker` and register it:

```php
Heckler::extendTracker('linear', fn (Container $app): Tracker => $app->make(LinearTracker::class));
```

then set `HECKLER_TRACKER=linear`. The contract is pinned to one target (a project, a team, a repository), which is never a parameter: `name()`, `target()`, `searchOpen($terms, $limit)`, `find($key)`, `findByIdempotencyKey($key)`, `create(NewIssue)`, `comment($key, IssueBody)` (returns the comment id) and `supports(TrackerCapability)`. Optional capabilities, each an interface and a `TrackerCapability` case: `LinksIssues`, `UploadsAttachments`, `ReceivesWebhooks` (validator, delivery header, secrets, payload parser), `NativeIdempotency`, `MapsPriority` and `RedactsContent` (`redactIssue()`, `redactComment()`, for erasure).

The rules a driver must keep:

- **The write guard.** Every write by key (comment, link, attach, redact) calls `find()` on that key first and throws `TrackerTargetViolationException` unless the issue's actual target is the configured one. `find()` returns null for a malformed key, a missing issue or one outside the target.
- **Rendering.** Build nothing from vendor formats in Heckler: bodies arrive as `IssueBody` (headings, paragraphs, verbatim blocks, facts, lists). Render with a renderer that never interprets customer text: `AdfRenderer` for Jira (text nodes only, no marks, verbatim as a code block, a null fact as "—"), `MarkdownRenderer` for Markdown trackers (verbatim in a fence longer than any backtick run inside it; other text escaped for Markdown and HTML, `@` mentions broken and `#123` auto-links neutralised).
- **Errors.** Wrap vendor errors; a rate limit becomes `TrackerRateLimitedException($retryAfterSeconds)`, missing config `TrackerNotConfiguredException` naming the env var.
- **State.** Read config on every call and hold no per-request state (Octane). Take labels, project, issue type, assignee and link type only from config.

Notes for the drivers designed but not built:

| | Linear | GitHub Issues |
| --- | --- | --- |
| Target | team id (+ optional project) | `owner/repo` |
| Search | `searchIssues` in the team, open state types | search API `repo:… is:issue is:open` |
| Idempotency | `NativeIdempotency`: `issueCreate(id: idempotency_key)` | body marker `<!-- feedback:{key} -->` plus search; best effort |
| Links | `LinksIssues` (`issueRelationCreate`, related) | none; a "Possibly related" body line |
| Attachments | `UploadsAttachments` (upload, then `attachmentCreate`) | none; the inbox reference |
| Webhooks | `Linear-Signature` (hex HMAC), `Linear-Delivery`, `webhookTimestamp` within `sync.webhooks.tolerance_seconds` | `X-Hub-Signature-256: sha256=…`, `X-GitHub-Delivery` |
| Body | `MarkdownRenderer` | `MarkdownRenderer` |
| Erasure | `issueUpdate`, `commentUpdate` | edit the issue body, edit the comment |
| States | state types map to `IssueStateCategory` directly | `open` → `unstarted`; `closed` + `completed` → `done`; `closed` + `not_planned` or `duplicate` → `cancelled` |
| Rate limits | 429 with `Retry-After`; the `RATELIMITED` GraphQL error | 403 or 429 with `retry-after` or `x-ratelimit-reset` |

Scope each credential to its target: a Linear team-scoped key, a fine-grained GitHub token on one repository with Issues read and write.

## Configuration

Every section of `config/heckler.php`, with its banner in the file:

| Key | Holds |
| --- | --- |
| `enabled` | The master switch (`HECKLER_ENABLED`). |
| `pseudonym_key` | The key of reporter pseudonyms (`HECKLER_PSEUDONYM_KEY`). |
| `reference_prefix` | The prefix of public references (`FR-`). |
| `types` | The feedback types: `label`, `file`, `tracker_type`. |
| `submissions` | `enabled`, `default_type`, message lengths, `max_links`, `repeat_window_minutes`. |
| `rate_limit` | `per_user` and `per_organization` caps. |
| `context` | `page.strip_query`, `capture_user_agent`. |
| `attachments` | `enabled` (off), `disk`, limits, `mimes`, `strip_metadata`, `require_clean_scan`, `scan_wait_minutes`. |
| `redaction` | `enabled`, `at_rest`. |
| `filing` | `enabled` (off), `mode` (`review` or `auto`), `max_per_hour`. |
| `pipeline` | Queue `connection` and `queue`, `tries`, `backoff`, `stale_after_minutes`. |
| `triage` | `enabled`, `provider`, `model`, `product_description`, `max_steps`, `search_limit`, `timeout`, `max_output_tokens`, `apply_priority`, `fail_open`. |
| `tracker` | `driver`, `include_reporter`, `include_organization`, and `jira` (site, gateway, cloud id, project, issue type, labels, idempotency label prefix, assignee, link type, priority map, cancelled resolutions, timeouts, `auth`, `webhook`). |
| `public_status` | `map`: issue state category to public status. |
| `sync` | `webhooks` (`enabled`, `body_policy`, `tolerance_seconds`) and `reconcile` (`enabled`, `stale_after_minutes`, `max_per_run`). |
| `notifications` | `enabled`, `channels`, `on`. |
| `sla` | `review_hours`. |
| `reporter` | `attributes` sent under `include_reporter = identity`. |
| `retention` | `days`, `attachment_days`. |
| `tables` | The `reports` and `attachments` table names. |
| `database` | `connection` (`HECKLER_DB_CONNECTION`). |
| `impex` | `enabled`: the webhook channel and sync flow. |
| `audit` | `enabled`: Keen auditing. |
| `spotlight` | `enabled`, `events`: the events Spotlight tracks, when it is installed. |
| `keen` | `history.routes`, `history.mcp`: whether Heckler serves its history route and tool (both on). |
| `cortex` | `enabled`, `server`, `tools`: the agent's registration and Heckler's tools in Cortex. |
| `routes` | `enabled`, `prefix`, `middleware`, `submit_limiter`, `unsubscribe_middleware`. |
| `mcp` | `web` (`enabled`, `route`, `middleware`) and `local` (`enabled`, `handle`). |
| `authorization` | `enabled`. |
| `abilities` | The ability each check asks for. |
| `policies` | The policy of each model. |

`filing.mode` outside `review|auto` and `tracker.include_reporter` outside `none|pseudonymous|identity` fail at boot.

## Not built yet

- The Linear and GitHub Issues drivers (the contract, `MarkdownRenderer` and the notes above are ready for them), and Linear customer requests.
- Jira OAuth 2.0 app webhooks; v1 takes admin webhooks with a shared secret.
- Attachments over MCP; anonymous submissions; a public status page.
- Voting, themes and clustering, NPS and CSAT.
- Alerts on overdue reports (the SLA is a field and a filter only).
- Outbound filing as an Impex flow (it is a queued job).

## What is not verified

No live Jira, model or tracker call runs anywhere in the test suite or CI. The Jira driver is tested with `Http::fake` against payloads written from Atlassian's documentation (REST v3, ADF, `search/jql`, the OAuth token endpoint, webhook bodies and `X-Hub-Signature`); triage with `fakeTriage()` and `HecklerTriageAgent::fake()`; sync with webhook fixtures signed in the test. Before relying on it, file a report end to end against a test Jira project, register the webhook and watch a status change come back, and run triage against your chosen model. The Atrium module's axe-core check covers the automated WCAG 2.2 AA rules only; reflow, text spacing and focus not obscured are not covered by a test and need a manual check.

## Testing

```bash
composer test
```

Runs static analysis, the format check, type coverage and the Pest suite.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## License

Heckler is open-sourced software licensed under the [MIT license](LICENSE.md).
