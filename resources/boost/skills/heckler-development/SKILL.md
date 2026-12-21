---
name: heckler-development
description: >
  Configure and apply the Heckler package in Laravel applications: product
  feedback capture, agent triage, issue-tracker filing and two-way sync.
license: MIT
metadata:
  author: Jay Fletcher
---

# Heckler

Use this skill when a Laravel application needs to collect product feedback with the Heckler package, connect it to an issue tracker, or test code that touches it.

## Primary Goal

- apply the `refactor-circus/heckler` package's public API in the smallest correct way

## Workflow

### 1. Inspect the Laravel app context

- confirm the app is a Laravel project with `refactor-circus/heckler` installed, its migrations and those of Keen, Impex and Cortex published (`vendor:publish --tag=keen-migrations`, `impex-migrations`, `cortex-migrations`, `heckler-migrations`) and run
- check that Passport's `auth:api` guard is set up (the API and MCP routes use it), a queue worker runs, and the schedule has `heckler:sync` hourly and `heckler:prune` daily
- read `config/heckler.php`: `tracker.driver` (`null` keeps everything in the inbox; `jira` files), `filing.enabled` (off by default), `filing.mode` (`review` by default), `types`, `tracker.include_reporter`

### 2. Apply the package's public API

Set host hooks once, from a service provider's `boot()`. Each closure is called per use; never capture request state in it.

```php
use RefactorCircus\Heckler\Facades\Heckler;

Heckler::gateUsing(fn (string $switch, ?Authenticatable $user): bool => ...);    // switches: feedback, submit, filing; $user is null in queued jobs
Heckler::organizationUsing(fn (Authenticatable $user) => $user->currentTeam);   // a model, ['type', 'id', 'name'] or null
Heckler::factsUsing(fn (ReportModel $report): array => ['Plan' => ...]);        // extra issue-body facts, redacted before they leave
Heckler::redactUsing(fn (string $text, string $field): string => ...);          // runs after the built-in patterns
Heckler::scanAttachmentsUsing(fn (AttachmentModel $file): ScanResult => ...);   // ScanResult::clean(), infected(), error()
Heckler::reportUrlUsing(fn (ReportModel $report): ?string => url("/feedback/{$report->reference}"));
Heckler::notifyUsing(fn (ReportModel $report, PublicStatus $from, PublicStatus $to): bool => false); // true skips Heckler's notification
Heckler::extendTracker('linear', fn (Container $app): Tracker => $app->make(LinearTracker::class));
```

- A feature flag (Pennant or PennantPlus) belongs in the host's `gateUsing()` closure; Heckler never requires Pennant.
- To route questions to support, listen for `ReportKeptInInboxActionEvent` (reference and type); there is no routing hook.
- To react to status changes, listen for `ReportPublicStatusChangedActionEvent`; for issues that vanished, `ReportIssueLostActionEvent`.
- Submit from your own code through `SubmitReportAction::execute(SubmitReportData, $user)`; it applies the same guards as the API and MCP.
- For Jira: set `HECKLER_TRACKER=jira`, the `HECKLER_JIRA_*` values, `HECKLER_PSEUDONYM_KEY`, and register an admin webhook with a shared secret (`HECKLER_JIRA_WEBHOOK_SECRET`) at `POST {impex prefix}/channels/heckler.jira`. Turn `HECKLER_FILING_ENABLED` on last.
- Privacy requests go through `heckler:export {id} {--type=}` and `heckler:forget {id} {--type=}`.

### 3. Test without a model or a tracker

```php
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Domains\Tracker\Enums\TrackerCapability;

$tracker = Heckler::fakeTracker([TrackerCapability::LinksIssues]);
$triage = Heckler::fakeTriage([['outcome' => 'new', 'type' => 'bug', 'summary' => 'Export does nothing']]);

// submit, approve ...

$tracker->assertCreated();
$tracker->transition('FAKE-1', IssueStateCategory::Done);
```

Use `HecklerTriageAgent::fake([...])` instead of `fakeTriage()` when the test should go through the real agent and its output guard. Keep `Http::preventStrayRequests()` on.

## Rules, References, and Templates

Read before executing:

- the package README, for the pipeline, the Jira setup, the privacy model, the API routes, the MCP tools, the abilities and the configuration

## Examples

- local-only feedback: install, keep `HECKLER_TRACKER=null`, place the Atrium `heckler.send` widget in the same spot on every screen, and let admins read the inbox
- Jira filing with review: configure the service account and webhook, keep `filing.mode` at `review`, and have admins approve from the inbox or with `approve-feedback-report-tool`
- gate feedback per plan with a PennantPlus flag per switch (`heckler-feedback`, `heckler-submit`, `heckler-filing`)

## Anti-patterns

- do not write `status` or `public_status` on a report directly, or call the tracker yourself; use the actions and jobs
- do not set `filing.mode` to `auto` without a reason; review is the human check before any tracker write
- do not let report text, triage output or user input choose the tracker project, labels, assignee or issue type
- do not show tracker comments, keys or the agent's reasoning to reporters; they get the public status and the admin's public note
- do not drop `auth:api` (or another authentication middleware) from `routes.middleware` or `mcp.web.middleware`
- do not reuse `app.key` as the pseudonym key, or commit `HECKLER_PSEUDONYM_KEY` or the Jira secrets
- do not expect redaction to catch everything; it lowers the risk only
