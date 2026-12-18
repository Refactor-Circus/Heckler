<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Enums;

use RefactorCircus\Heckler\Domains\Tracker\Contracts\LinksIssues;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\MapsPriority;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\NativeIdempotency;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\ReceivesWebhooks;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\RedactsContent;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\UploadsAttachments;

/**
 * What a tracker driver can do beyond the base contract. A driver that has
 * a capability implements its interface and answers true to
 * `Tracker::supports()`; callers ask `supports()` before using it.
 *
 * The design target, of which v1 builds the Jira column:
 *
 * | Capability          | Jira (v1)                      | Linear (later)                       | GitHub Issues (later)               |
 * |---------------------|--------------------------------|--------------------------------------|-------------------------------------|
 * | LinksIssues         | `issueLink` (Relates)          | `issueRelationCreate` (related)      | none: a "Possibly related" line     |
 * | UploadsAttachments  | issue attachments              | file upload, then `attachmentCreate` | none: an inbox reference            |
 * | ReceivesWebhooks    | `X-Hub-Signature: sha256=…`    | `Linear-Signature`, `webhookTimestamp` | `X-Hub-Signature-256: sha256=…`   |
 * | NativeIdempotency   | no: a label, looked up by JQL  | `issueCreate(id: idempotency_key)`   | no: a body marker plus search       |
 * | MapsPriority        | `priority_map` to a name       | priority number                      | none                                |
 * | RedactsContent      | edit description, edit comment | `issueUpdate`, `commentUpdate`       | edit issue body, edit comment       |
 */
enum TrackerCapability: string
{
    case LinksIssues = 'links_issues';
    case UploadsAttachments = 'uploads_attachments';
    case ReceivesWebhooks = 'receives_webhooks';
    case NativeIdempotency = 'native_idempotency';
    case MapsPriority = 'maps_priority';
    case RedactsContent = 'redacts_content';

    /**
     * The interface a driver with this capability implements.
     *
     * @return class-string
     */
    public function contract(): string
    {
        return match ($this) {
            self::LinksIssues => LinksIssues::class,
            self::UploadsAttachments => UploadsAttachments::class,
            self::ReceivesWebhooks => ReceivesWebhooks::class,
            self::NativeIdempotency => NativeIdempotency::class,
            self::MapsPriority => MapsPriority::class,
            self::RedactsContent => RedactsContent::class,
        };
    }
}
