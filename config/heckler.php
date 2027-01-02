<?php

declare(strict_types=1);

use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Attachment\Policies\AttachmentPolicy;
use RefactorCircus\Heckler\Domains\Report\Events\ReportApprovedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportConsentUpdatedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportDismissedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterExportedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReporterForgottenActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportFiledActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportKeptInInboxActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportRetriedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Events\ReportSubmittedActionEvent;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Domains\Report\Policies\ReportPolicy;

return [

    /*
    |--------------------------------------------------------------------------
    | Heckler
    |--------------------------------------------------------------------------
    |
    | The master switch for product feedback (HECKLER_ENABLED). Off, every
    | gate switch (`feedback`, `submit`, `filing`) answers false: the submit
    | tool is not offered, the API refuses new reports and nothing is triaged
    | or filed. Reports already stored stay readable.
    |
    | A host that needs finer control (per organization, per plan, a
    | PennantPlus flag) adds a gate with Heckler::gateUsing().
    |
    */

    'enabled' => filter_var(env('HECKLER_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Pseudonym key
    |--------------------------------------------------------------------------
    |
    | The secret the reporter's pseudonym is made with when
    | `tracker.include_reporter` is `pseudonymous` (HECKLER_PSEUDONYM_KEY): a
    | stable HMAC-SHA256 of the user, so support can tell that two issues
    | came from one person without learning who. It is deliberately not
    | `app.key`, so rotating the app key keeps pseudonyms stable.
    |
    | SECURITY: treat it as a secret and keep it out of version control.
    | Missing while pseudonyms are on, a tracker write fails and the report
    | is marked failed, naming this variable; nothing is filed with identity.
    |
    */

    'pseudonym_key' => env('HECKLER_PSEUDONYM_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Reference prefix
    |--------------------------------------------------------------------------
    |
    | Each report gets a public reference, this prefix and a ULID
    | (`FR-01J…`), which the reporter can ask about. The report's internal
    | id and its idempotency key are never shown.
    |
    */

    'reference_prefix' => 'FR-',

    /*
    |--------------------------------------------------------------------------
    | Types
    |--------------------------------------------------------------------------
    |
    | The kinds of feedback a reporter can pick, by key. Add, remove or
    | relabel them freely; the `type` input is validated against these keys.
    |
    | label:        What the reporter sees.
    | file:         Whether a report of this type goes to the issue tracker.
    |               A type that does not file stays in the inbox: it is
    |               still triaged (for spam and sentiment), then rests as
    |               filed with no issue, and ReportKeptInInboxActionEvent
    |               fires so a host can route it (questions to support).
    | tracker_type: The tracker's issue type for this type (a Jira issue
    |               type name); null uses `tracker.jira.issue_type`.
    |
    */

    'types' => [
        'bug' => ['label' => 'Bug', 'file' => true, 'tracker_type' => 'Bug'],
        'idea' => ['label' => 'Idea', 'file' => true, 'tracker_type' => 'Story'],
        'question' => ['label' => 'Question', 'file' => false, 'tracker_type' => null],
        'praise' => ['label' => 'Praise', 'file' => false, 'tracker_type' => null],
        'other' => ['label' => 'Other', 'file' => true, 'tracker_type' => 'Task'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Submissions
    |--------------------------------------------------------------------------
    |
    | enabled:               Accept new reports. Off, the submit tool is not
    |                        offered and the API refuses them; reporters can
    |                        still read their reports.
    | default_type:          The type of a report that names none.
    | message_min_length:    The shortest message accepted, in characters.
    | message_max_length:    The longest.
    | max_links:             More URLs than this in one message is refused
    |                        as likely spam.
    | repeat_window_minutes: The same person sending the same message again
    |                        within this window is told it is already logged.
    |
    */

    'submissions' => [
        'enabled' => filter_var(env('HECKLER_SUBMISSIONS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'default_type' => 'other',
        'message_min_length' => 10,
        'message_max_length' => 5000,
        'max_links' => 5,
        'repeat_window_minutes' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate limits
    |--------------------------------------------------------------------------
    |
    | Domain caps on new reports, checked on every surface (API, MCP, a
    | host's own call): over a cap, the answer is a validation error on
    | `message`. They protect the inbox, the model and the tracker from a
    | flood (OWASP API4:2023, LLM10:2025).
    |
    | per_user:         Reports one user may send in `decay_seconds`.
    | per_organization: Reports one organization may send, when the host
    |                   resolves organizations with organizationUsing().
    |
    | The HTTP endpoint also has its own edge limiter; see
    | `routes.submit_limiter`.
    |
    */

    'rate_limit' => [
        'per_user' => ['max' => 5, 'decay_seconds' => 3600],
        'per_organization' => ['max' => 50, 'decay_seconds' => 3600],
    ],

    /*
    |--------------------------------------------------------------------------
    | Context
    |--------------------------------------------------------------------------
    |
    | What is captured beside the message: the surface (api, mcp), the MCP
    | server, the page, the user agent and the organization. The IP address
    | is never stored.
    |
    | page.strip_query:   Store and forward the page without its query
    |                     string and fragment, which often carry tokens.
    |                     Leave it on.
    | capture_user_agent: Store the reporter's user agent.
    |
    */

    'context' => [
        'page' => [
            'strip_query' => filter_var(env('HECKLER_STRIP_PAGE_QUERY', true), FILTER_VALIDATE_BOOLEAN),
        ],
        'capture_user_agent' => filter_var(env('HECKLER_CAPTURE_USER_AGENT', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachments
    |--------------------------------------------------------------------------
    |
    | Screenshots sent with a report over the API. Off by default
    | (HECKLER_ATTACHMENTS_ENABLED); while off, a request carrying files is
    | refused, not silently stripped. Attachments never go to the model.
    |
    | disk:               A private disk of config/filesystems.php. Files are
    |                     stored under a random path, never their own name.
    | max_files:          Files per report.
    | max_kilobytes:      The largest file accepted.
    | mimes:              Accepted types, sniffed from the file's content and
    |                     matched to its extension. `pdf` and `txt` may be
    |                     added; SVG and HTML are never accepted.
    | max_dimension:      The widest and tallest image accepted, in pixels.
    | strip_metadata:     Re-encode images with GD, dropping EXIF and GPS.
    |                     Needs ext-gd: boot fails without it while this and
    |                     attachments are both on.
    | require_clean_scan: Forward a file to the tracker only once the host's
    |                     scanner (Heckler::scanAttachmentsUsing()) passed it.
    |                     With no scanner every file is `unscanned` and stays
    |                     in the inbox.
    | scan_wait_minutes:  How long filing waits for pending scans before it
    |                     files without the unscanned files.
    |
    | SECURITY: keep the disk private. Files are served only through the
    | authorized API route, as downloads with `nosniff`.
    |
    */

    'attachments' => [
        'enabled' => filter_var(env('HECKLER_ATTACHMENTS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'disk' => env('HECKLER_ATTACHMENTS_DISK', 'local'),
        'max_files' => 3,
        'max_kilobytes' => 5120,
        'mimes' => ['png', 'jpeg', 'webp'],
        'max_dimension' => 8000,
        'strip_metadata' => filter_var(env('HECKLER_ATTACHMENTS_STRIP_METADATA', true), FILTER_VALIDATE_BOOLEAN),
        'require_clean_scan' => filter_var(env('HECKLER_ATTACHMENTS_REQUIRE_CLEAN_SCAN', true), FILTER_VALIDATE_BOOLEAN),
        'scan_wait_minutes' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redaction
    |--------------------------------------------------------------------------
    |
    | Pattern redaction of secrets and personal data (emails, phone numbers,
    | card numbers passing Luhn, IBANs, US SSNs, JWTs, bearer tokens, AWS
    | access key ids, PEM private keys, `password=…` style secrets) in the
    | message, the metadata values, the page and the public note. Each match
    | becomes `[redacted:{kind}]`; only the count is stored. Host rules added
    | with Heckler::redactUsing() run after these.
    |
    | enabled: Redact before any text leaves for the model or the tracker
    |          (HECKLER_REDACTION_ENABLED). Leave it on.
    | at_rest: Also store the redacted text. Off, the reporter sees their own
    |          words; on, nobody does.
    |
    | Pattern redaction lowers the risk; it does not guarantee removal.
    |
    */

    'redaction' => [
        'enabled' => filter_var(env('HECKLER_REDACTION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'at_rest' => filter_var(env('HECKLER_REDACTION_AT_REST', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Filing
    |--------------------------------------------------------------------------
    |
    | Whether, and how, reports reach the issue tracker.
    |
    | enabled:      Write to the tracker at all (HECKLER_FILING_ENABLED). Off
    |               by default: reports wait in the inbox as deferred.
    | mode:         `review` (the default, HECKLER_FILING_MODE): an admin
    |               approves each report before it is filed, a human in the
    |               loop for every action with an external effect (OWASP
    |               LLM06:2025). `auto`: triaged reports file at once. Any
    |               other value fails at boot.
    | max_per_hour: Reports filed in one hour at most; more wait as deferred,
    |               protecting the tracker from a flood.
    |
    */

    'filing' => [
        'enabled' => filter_var(env('HECKLER_FILING_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'mode' => env('HECKLER_FILING_MODE', 'review'),
        'max_per_hour' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pipeline
    |--------------------------------------------------------------------------
    |
    | The queued jobs that triage and file a report.
    |
    | connection / queue:  Where they run; null uses the app's default.
    | tries:               Attempts per job.
    | backoff:             Seconds between attempts.
    | stale_after_minutes: A report stuck triaging or filing this long is
    |                      stale, and `heckler:retry --stale` picks it up.
    |
    | Job payloads carry the report's id only, never its text.
    |
    */

    'pipeline' => [
        'connection' => env('HECKLER_QUEUE_CONNECTION'),
        'queue' => env('HECKLER_QUEUE'),
        'tries' => 3,
        'backoff' => [30, 120],
        'stale_after_minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Triage
    |--------------------------------------------------------------------------
    |
    | A Cortex agent (`heckler-triage`) reads each report, redacted, and
    | advises: its type, sentiment, priority, a spam or abuse flag, and
    | whether it duplicates an open issue. It has one read-only tool, the
    | tracker search pinned to the configured target, and never writes.
    | Its answer is checked before use; the reporter's own type is kept.
    |
    | enabled:             Run the agent (HECKLER_TRIAGE_ENABLED). Off,
    |                      reports go to filing or review untriaged.
    | provider / model:    A provider of config/ai.php and one of its models
    |                      (HECKLER_TRIAGE_PROVIDER, HECKLER_TRIAGE_MODEL);
    |                      null uses the AI SDK's default.
    | product_description: Who the feedback is about, in the agent's prompt.
    |                      A prompt published in Cortex replaces it.
    | max_steps:           Tool calls and turns the agent may take.
    | search_limit:        Open issues one search returns at most.
    | timeout:             Seconds one model call may take.
    | max_output_tokens:   The longest answer the model may give.
    | apply_priority:      Send the agent's priority to the tracker.
    | fail_open:           When the model fails, carry on untriaged rather
    |                      than fail the report.
    |
    */

    'triage' => [
        'enabled' => filter_var(env('HECKLER_TRIAGE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'provider' => env('HECKLER_TRIAGE_PROVIDER'),
        'model' => env('HECKLER_TRIAGE_MODEL'),
        'product_description' => 'a software product',
        'max_steps' => 6,
        'search_limit' => 10,
        'timeout' => 30,
        'max_output_tokens' => 1024,
        'apply_priority' => filter_var(env('HECKLER_TRIAGE_APPLY_PRIORITY', false), FILTER_VALIDATE_BOOLEAN),
        'fail_open' => filter_var(env('HECKLER_TRIAGE_FAIL_OPEN', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tracker
    |--------------------------------------------------------------------------
    |
    | The issue tracker reports are filed in, pinned to one target (a Jira
    | project). The target is never taken from a report or from the model.
    |
    | driver:               `null` (the default, HECKLER_TRACKER): no tracker;
    |                       the inbox is the product. `jira`: Jira Cloud. A
    |                       host adds others with Heckler::extendTracker().
    | include_reporter:     What the tracker learns of the reporter: `none`,
    |                       `pseudonymous` (the default: a stable pseudonym,
    |                       see `pseudonym_key`) or `identity` (the
    |                       attributes in `reporter.attributes`, read at
    |                       filing time, never stored). Any other value fails
    |                       at boot.
    | include_organization: Send the organization's display name.
    |
    | jira.site_url:        Your site (https://acme.atlassian.net), used for
    |                       issue links; null leaves links out.
    | jira.gateway_url:     The Atlassian API gateway the REST calls go
    |                       through, with `cloud_id` (HECKLER_JIRA_CLOUD_ID).
    | jira.project_key:     The one project reports are filed in.
    | jira.issue_type:      The issue type for a type with no tracker_type.
    | jira.labels:          Labels on every issue Heckler creates. The
    |                       idempotency label, `reference_label_prefix` and
    |                       the report's key, is added to these.
    | jira.default_assignee_account_id: Assign new issues to this account.
    | jira.relates_link_type: The link type for a possibly related issue.
    | jira.priority_map:    Heckler priority to Jira priority name, used only
    |                       with `triage.apply_priority`.
    | jira.cancelled_resolutions: Resolutions that close an issue as
    |                       cancelled rather than done.
    | jira.timeout:         Request and connect timeouts, in seconds.
    | jira.auth.driver:     `oauth` (the default: client credentials, a
    |                       service account) or `basic` (an account's email
    |                       and API token). Any other value fails. OAuth and
    |                       scoped API tokens go through the gateway with
    |                       `cloud_id`; `basic` with no `cloud_id` calls
    |                       `site_url` directly, as a classic (unscoped) API
    |                       token needs. The OAuth token is cached under
    |                       `auth.oauth.cache_key` for `auth.oauth.ttl`.
    | jira.webhook.secret:  The secret of the admin-registered webhook
    |                       (X-Hub-Signature). Without one, every delivery is
    |                       refused. `previous_secrets` accepts the old ones
    |                       while you rotate.
    |
    | SECURITY: scope each credential to its one target: a Jira project role
    | for the service account (a Linear team-scoped key, a fine-grained
    | GitHub token on one repository with Issues read and write, when those
    | drivers ship). Heckler re-checks the target on every write by key
    | anyway. Jira's scoped credentials work only through the gateway. These
    | values are read only from here and are never logged, returned or
    | audited.
    |
    */

    'tracker' => [
        'driver' => env('HECKLER_TRACKER', 'null'),
        'include_reporter' => env('HECKLER_INCLUDE_REPORTER', 'pseudonymous'),
        'include_organization' => filter_var(env('HECKLER_INCLUDE_ORGANIZATION', true), FILTER_VALIDATE_BOOLEAN),

        'jira' => [
            'site_url' => env('HECKLER_JIRA_SITE_URL'),
            'gateway_url' => env('HECKLER_JIRA_GATEWAY_URL', 'https://api.atlassian.com/ex/jira'),
            'cloud_id' => env('HECKLER_JIRA_CLOUD_ID'),
            'project_key' => env('HECKLER_JIRA_PROJECT_KEY'),
            'issue_type' => env('HECKLER_JIRA_ISSUE_TYPE', 'Task'),
            'labels' => ['feedback'],
            'reference_label_prefix' => 'feedback-key-',
            'default_assignee_account_id' => env('HECKLER_JIRA_DEFAULT_ASSIGNEE'),
            'relates_link_type' => 'Relates',
            'priority_map' => [
                'low' => 'Low',
                'normal' => 'Medium',
                'high' => 'High',
                'urgent' => 'Highest',
            ],
            'cancelled_resolutions' => ["Won't Do", "Won't Fix", 'Duplicate', 'Cannot Reproduce'],
            'timeout' => [
                'request' => 20,
                'connect' => 10,
            ],
            'auth' => [
                'driver' => env('HECKLER_JIRA_AUTH', 'oauth'),
                'oauth' => [
                    'token_url' => env('HECKLER_JIRA_TOKEN_URL', 'https://auth.atlassian.com/oauth/token'),
                    'client_id' => env('HECKLER_JIRA_CLIENT_ID'),
                    'client_secret' => env('HECKLER_JIRA_CLIENT_SECRET'),
                    'audience' => env('HECKLER_JIRA_AUDIENCE', 'api.atlassian.com'),
                    'cache_key' => '{heckler:jira-token}',
                    'ttl' => [2700, 3000],
                ],
                'basic' => [
                    'email' => env('HECKLER_JIRA_EMAIL'),
                    'token' => env('HECKLER_JIRA_API_TOKEN'),
                ],
            ],
            'webhook' => [
                'secret' => env('HECKLER_JIRA_WEBHOOK_SECRET'),
                'previous_secrets' => [],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Public status
    |--------------------------------------------------------------------------
    |
    | What a reporter sees of a filed report, derived from its issue's state
    | category, never typed in and never the tracker's own text. Before
    | filing it is `received`, or `under_review` once triaged; a dismissed
    | report is `closed`.
    |
    | map: Issue state category (triage, backlog, unstarted, started, done,
    |      cancelled) to public status (received, under_review, planned,
    |      in_progress, completed, closed).
    |
    */

    'public_status' => [
        'map' => [
            'triage' => 'under_review',
            'backlog' => 'planned',
            'unstarted' => 'planned',
            'started' => 'in_progress',
            'done' => 'completed',
            'cancelled' => 'closed',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sync
    |--------------------------------------------------------------------------
    |
    | Keeps reports in step with their issues.
    |
    | webhooks.enabled:           Receive the tracker's webhooks through an
    |                             Impex inbound channel (`heckler.jira`),
    |                             signature-checked. A webhook is only a hint:
    |                             the issue is always re-read from the tracker.
    | webhooks.body_policy:       Which deliveries' bodies Impex keeps:
    |                             `failures` (the default), `all` or `none`.
    | webhooks.tolerance_seconds: How old a signed timestamp may be, for
    |                             trackers that sign one.
    | reconcile.enabled:          `heckler:sync` re-reads filed reports'
    |                             issues; schedule it hourly. It also works
    |                             with webhooks off (poll-only).
    | reconcile.stale_after_minutes: Re-read an issue not synced for this long.
    | reconcile.max_per_run:      Issues one run reads at most.
    |
    */

    'sync' => [
        'webhooks' => [
            'enabled' => filter_var(env('HECKLER_SYNC_WEBHOOKS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'body_policy' => 'failures',
            'tolerance_seconds' => 60,
        ],
        'reconcile' => [
            'enabled' => filter_var(env('HECKLER_SYNC_RECONCILE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'stale_after_minutes' => 360,
            'max_per_run' => 200,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | Reporters who agreed to be contacted hear when their report's public
    | status changes, once per status. The message carries the reference,
    | the type, the start of their own message, the new status and an
    | admin's public note; never tracker keys, links or triage reasoning.
    | Mail carries a one-click unsubscribe (RFC 8058).
    |
    | enabled:  Send them (HECKLER_NOTIFICATIONS_ENABLED).
    | channels: Laravel notification channels.
    | on:       The public statuses that notify.
    |
    | A host sends its own message instead with Heckler::notifyUsing().
    |
    */

    'notifications' => [
        'enabled' => filter_var(env('HECKLER_NOTIFICATIONS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'channels' => ['mail', 'database'],
        'on' => ['planned', 'in_progress', 'completed', 'closed'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Service level
    |--------------------------------------------------------------------------
    |
    | review_hours: A report awaiting review longer than this is `overdue`
    |               in the inbox.
    |
    */

    'sla' => [
        'review_hours' => 72,
    ],

    /*
    |--------------------------------------------------------------------------
    | Reporter
    |--------------------------------------------------------------------------
    |
    | attributes: The user attributes sent to the tracker when
    |             `tracker.include_reporter` is `identity`, read at filing
    |             time and never stored on the report. A deleted user
    |             shows as "—".
    |
    */

    'reporter' => [
        'attributes' => ['name', 'email'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | days:            Prune reports that are dismissed, filed or resolved
    |                  and older than this, and any report older than twice
    |                  this. null keeps everything; 0 prunes those at once.
    |                  Run `model:prune` (or `heckler:prune`) on a schedule.
    | attachment_days: Delete attachment files sooner than their report.
    |
    | `heckler:export` and `heckler:forget` answer access and erasure
    | requests (GDPR Art. 15, 17, 20).
    |
    */

    'retention' => [
        'days' => 180,
        'attachment_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    |
    | The table each record lives in. Change a name before the migrations run.
    |
    */

    'tables' => [
        'reports' => 'heckler_reports',
        'attachments' => 'heckler_attachments',
    ],

    /*
    |--------------------------------------------------------------------------
    | Database
    |--------------------------------------------------------------------------
    |
    | connection: The database connection Heckler's tables live on
    |             (HECKLER_DB_CONNECTION). Null, the default, is the app's
    |             default connection; set it before running the migrations.
    |             Reports keep their reporter as a plain morph, never a
    |             foreign key, so the users may live elsewhere.
    |
    */

    'database' => [
        'connection' => env('HECKLER_DB_CONNECTION'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Impex
    |--------------------------------------------------------------------------
    |
    | Heckler requires refactor-circus/impex, which receives tracker webhooks
    | on its signed channel endpoint (outside Heckler's own auth group; the
    | host's throttle for `impex.routes` applies) and runs the
    | `heckler-sync-issue` flow, with delivery-id dedupe and a ledger.
    |
    | enabled: On by default (HECKLER_IMPEX_ENABLED). Off, no channel or flow
    |          is registered and the only sync is the reconcile command.
    |
    */

    'impex' => [
        'enabled' => filter_var(env('HECKLER_IMPEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit
    |--------------------------------------------------------------------------
    |
    | Heckler keeps no history of its own. refactor-circus/keen, the suite's
    | audit log, records what people do with reports (submitted, approved,
    | filed, dismissed), labelled by reference, with the message, metadata,
    | page, user agent, public note and attachment names redacted. Guests
    | are refused; the whole history needs the heckler.audit.view ability,
    | one report's history `view` on it.
    |
    | enabled: On by default (HECKLER_AUDIT_ENABLED). Off, Keen records
    |          nothing of Heckler's.
    |
    | With Laravel Pennant, `audit.enabled` is only the starting value of the
    | `heckler.keen` flag, which then decides, for everyone.
    |
    */

    'audit' => [
        'enabled' => filter_var(env('HECKLER_AUDIT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Spotlight
    |--------------------------------------------------------------------------
    |
    | refactor-circus/spotlight, the suite's analytics, tracks these events
    | for signed-in users when it is installed. Without it, nothing reads
    | this section.
    |
    | enabled: On by default (HECKLER_SPOTLIGHT_ENABLED). With Laravel Pennant
    |          this is only the starting value of `heckler.spotlight`.
    | events:  The events to track, by class, and the name of each in your
    |          analytics. Each stores the keys of its models and its enums,
    |          numbers and booleans, never text. Remove a line to stop
    |          tracking it, or add any other event of Heckler's, such as a
    |          failed one (`...FailedActionEvent`). `spotlight.events` in
    |          Spotlight's own config wins over this list.
    |
    */

    'spotlight' => [
        'enabled' => filter_var(env('HECKLER_SPOTLIGHT_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'events' => [
            ReportSubmittedActionEvent::class => 'Report Submitted',
            ReportApprovedActionEvent::class => 'Report Approved',
            ReportDismissedActionEvent::class => 'Report Dismissed',
            ReportFiledActionEvent::class => 'Report Filed',
            ReportRetriedActionEvent::class => 'Report Retried',
            ReportKeptInInboxActionEvent::class => 'Report Kept In Inbox',
            ReportConsentUpdatedActionEvent::class => 'Report Consent Updated',
            ReporterExportedActionEvent::class => 'Reporter Exported',
            ReporterForgottenActionEvent::class => 'Reporter Forgotten',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Keen history
    |--------------------------------------------------------------------------
    |
    | Whether Heckler serves its history, read from Keen's audit log, on its
    | own surfaces. Both are signed-in surfaces (the JSON API behind
    | `routes.middleware`, the MCP server behind its auth), so both are on by
    | default. Read strictly: only the boolean true serves. Keen's
    | `keen.history.enabled` still switches every package's history off.
    |
    | history.routes: GET {routes.prefix}/history (heckler.history.index) in
    |                 Heckler's route group (HECKLER_KEEN_HISTORY_ROUTES).
    |                 Read when the routes load: re-run route:cache after
    |                 changing it.
    | history.mcp:    list-heckler-history-tool on Heckler's MCP server
    |                 (HECKLER_KEEN_HISTORY_MCP), offered while auditing is
    |                 on.
    |
    */

    'keen' => [
        'history' => [
            'routes' => filter_var(env('HECKLER_KEEN_HISTORY_ROUTES', true), FILTER_VALIDATE_BOOLEAN),
            'mcp' => filter_var(env('HECKLER_KEEN_HISTORY_MCP', true), FILTER_VALIDATE_BOOLEAN),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cortex
    |--------------------------------------------------------------------------
    |
    | Heckler requires refactor-circus/cortex. The triage agent is a Cortex
    | concrete agent (`heckler-triage`), so its prompt is versioned and can
    | be overridden without a deploy; its one tool cannot be. Cortex also
    | pulls Heckler's MCP server and offers its tools to its agents, each as
    | `heckler__{tool}`; Cortex reads this section.
    |
    | enabled: On by default (HECKLER_CORTEX_ENABLED). Off, the agent is not
    |          registered (it still runs, with its prompt in code) and
    |          Heckler's tools are kept away from Cortex's agents.
    | server:  The server's name in Cortex.
    | tools:   Limits which tools are offered (null offers all).
    |
    */

    'cortex' => [
        'enabled' => filter_var(env('HECKLER_CORTEX_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'server' => 'heckler',
        'tools' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | enabled:                Serve the JSON API (HECKLER_ROUTES_ENABLED).
    | prefix:                 Where it is served.
    | middleware:             Runs behind Passport's `auth:api` by default. To
    |                         keep another guard, replace `auth:api`, but
    |                         always keep an authentication middleware here:
    |                         without one anyone who reaches the routes can
    |                         send and read feedback.
    | submit_limiter:         The edge limiter on POST reports, `max,minutes`
    |                         per user (per IP for guests); over it, 429 with
    |                         Retry-After. Separate from `rate_limit`.
    | unsubscribe_middleware: The middleware of the signed one-click
    |                         unsubscribe link in mail, which sits outside the
    |                         auth group: the signature is its authentication.
    |
    */

    'routes' => [
        'enabled' => filter_var(env('HECKLER_ROUTES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'prefix' => 'api/heckler',
        'middleware' => ['api', 'auth:api'],
        'submit_limiter' => '10,1',
        'unsubscribe_middleware' => ['api'],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP
    |--------------------------------------------------------------------------
    |
    | Heckler's MCP server: an agent can log feedback for the signed-in user
    | and read its status; admins also approve, retry and dismiss reports.
    |
    | web:   Serve it over HTTP at `route`, behind `middleware`. On by default
    |        (HECKLER_MCP_WEB_ENABLED); always keep an authentication
    |        middleware here.
    | local: Serve it over stdio as `php artisan mcp:start heckler`. On only
    |        while APP_ENV is `local` (HECKLER_MCP_LOCAL_ENABLED).
    |
    */

    'mcp' => [
        'web' => [
            'enabled' => filter_var(env('HECKLER_MCP_WEB_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'route' => 'mcp/heckler',
            'middleware' => ['api', 'auth:api'],
        ],
        'local' => [
            'enabled' => filter_var(env('HECKLER_MCP_LOCAL_ENABLED', env('APP_ENV') === 'local'), FILTER_VALIDATE_BOOLEAN),
            'handle' => 'heckler',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | enabled: On (the default, HECKLER_AUTHORIZATION_ENABLED), the JSON API
    |          and the MCP tools act as the signed-in user and check the
    |          policies below. Off, every signed-in caller passes, except
    |          that a report's consent stays its owner's alone. This is a
    |          security setting: leave it on in production.
    |
    | People read their own reports. The bundled policies ask the abilities
    | in `abilities` of the role store (Guardian), or of the Gate without
    | one, which denies an ability nobody defined:
    |
    | submit:     Send feedback (admin and member by default).
    | view_any:   Read every report and the inbox (admin).
    | manage:     Approve, retry and dismiss reports, and write the public
    |             note (admin).
    | view_audit: Read Heckler's whole history in the audit log (admin).
    |
    | `policies` is the policy the Gate uses for each Heckler model.
    |
    */

    'authorization' => [
        'enabled' => filter_var(env('HECKLER_AUTHORIZATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'abilities' => [
        'submit' => 'heckler.reports.submit',
        'view_any' => 'heckler.reports.view-any',
        'manage' => 'heckler.reports.manage',
        'view_audit' => 'heckler.audit.view',
    ],

    'policies' => [
        ReportModel::class => ReportPolicy::class,
        AttachmentModel::class => AttachmentPolicy::class,
    ],

];
