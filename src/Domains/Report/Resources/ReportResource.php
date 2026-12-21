<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Carbon;
use RefactorCircus\Heckler\Domains\Attachment\Resources\AttachmentResource;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A feedback report (criterion 28), in one of two field sets.
 *
 * Its sender sees what they sent and what they are told: the reference,
 * type, message, page, public status and note, when it was sent, their
 * consent and their attachments. With `withInternals()`, for `view-any`
 * holders, it adds the internal status, the classification, the triage
 * record, the outcome, the issue fields, the reporter and organization
 * morphs, `age_hours` and `overdue`.
 *
 * Neither set ever holds the ULID or the idempotency key. The request
 * picks the set from the caller's abilities; the resource reads nothing
 * from the request.
 *
 * @mixin ReportModel
 */
final class ReportResource extends JsonResource
{
    private bool $internals = false;

    /**
     * Add the fields only `view-any` holders see.
     */
    public function withInternals(bool $internals = true): self
    {
        $this->internals = $internals;

        return $this;
    }

    /**
     * Every field either set may hold: the sender's are required, the
     * inbox's are present only with `withInternals()`.
     *
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        $morph = fn (): Type => $schema->object([
            'type' => $schema->string()->required(),
            'id' => $schema->string()->required(),
        ])->nullable();

        return [
            'reference' => $schema->string()->description('The report\'s reference, its only public identifier.')->required(),
            'type' => $schema->string()->description('The type the sender picked (or the default).')->required(),
            'message' => $schema->string()->required(),
            'page' => $schema->string()->nullable()->required(),
            'public_status' => $schema->string()->enum(array_column(PublicStatus::cases(), 'value'))->description('The status the sender is shown.')->required(),
            'public_note' => $schema->string()->nullable()->description('A note from the team to the sender.')->required(),
            'submitted_at' => $schema->string()->nullable()->required(),
            'contact_consent' => $schema->boolean()->description('Whether the sender agreed to be told when the status changes.')->required(),
            'attachments' => $schema->array()->items($schema->object(AttachmentResource::schema($schema)))->required(),

            'status' => $schema->string()->enum(array_column(ReportStatus::cases(), 'value'))->description('The internal status (inbox only).'),
            'suggested_type' => $schema->string()->nullable()->description('The type triage suggested.'),
            'sentiment' => $schema->string()->nullable(),
            'priority' => $schema->string()->nullable(),
            'flag' => $schema->string()->nullable()->description('spam or abuse; null when not flagged.'),
            'summary' => $schema->string()->nullable(),
            'reasoning' => $schema->string()->nullable()->description('Why triage decided as it did.'),
            'decision' => $schema->object()->nullable()->description('The decision filing acts on: outcome, duplicate_of, related_to and by (triage or review).'),
            'redactions' => $schema->integer()->description('How many sensitive values redaction found.'),
            'surface' => $schema->string()->description('Where it was sent from: api, mcp, ...'),
            'server' => $schema->string()->nullable()->description('The MCP server it was sent through.'),
            'metadata' => $schema->object()->nullable(),
            'attempts' => $schema->integer(),
            'last_error' => $schema->string()->nullable(),
            'outcome' => $schema->string()->nullable()->description('new or duplicate, once filed.'),
            'tracker' => $schema->string()->nullable(),
            'issue_key' => $schema->string()->nullable(),
            'issue_url' => $schema->string()->nullable(),
            'related_key' => $schema->string()->nullable(),
            'issue_state' => $schema->string()->nullable(),
            'issue_resolution' => $schema->string()->nullable(),
            'reporter' => $morph(),
            'organization' => $morph(),
            'reviewed_by' => $morph(),
            'reviewed_at' => $schema->string()->nullable(),
            'triaged_at' => $schema->string()->nullable(),
            'filed_at' => $schema->string()->nullable(),
            'resolved_at' => $schema->string()->nullable(),
            'synced_at' => $schema->string()->nullable(),
            'age_hours' => $schema->integer()->description('Whole hours since it was sent.'),
            'overdue' => $schema->boolean()->description('Waiting for action longer than heckler.sla.review_hours.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ReportModel $report */
        $report = $this->resource;

        $fields = [
            'reference' => $report->reference,
            'type' => $report->type,
            'message' => $report->message,
            'page' => $report->page,
            'public_status' => $report->public_status->value,
            'public_note' => $report->public_note,
            'submitted_at' => self::time($report->submitted_at),
            'contact_consent' => $report->contact_consent,
            'attachments' => AttachmentResource::collection($report->relationLoaded('attachments') ? $report->attachments : [])->resolve($request),
        ];

        if (! $this->internals) {
            return $fields;
        }

        return [...$fields,
            'status' => $report->status->value,
            'suggested_type' => $report->suggested_type,
            'sentiment' => $report->sentiment?->value,
            'priority' => $report->priority?->value,
            'flag' => $report->flag?->value,
            'summary' => $report->summary,
            'reasoning' => $report->reasoning,
            'decision' => $report->decision,
            'redactions' => $report->redactions,
            'surface' => $report->surface,
            'server' => $report->server,
            'metadata' => $report->metadata === [] ? null : $report->metadata,
            'attempts' => $report->attempts,
            'last_error' => $report->last_error,
            'outcome' => $report->outcome?->value,
            'tracker' => $report->tracker,
            'issue_key' => $report->issue_key,
            'issue_url' => $report->issue_url,
            'related_key' => $report->related_key,
            'issue_state' => $report->issue_state?->value,
            'issue_resolution' => $report->issue_resolution?->value,
            'reporter' => ['type' => $report->user_type, 'id' => $report->user_id],
            'organization' => self::morph($report->organization_type, $report->organization_id),
            'reviewed_by' => self::morph($report->reviewed_by_type, $report->reviewed_by_id),
            'reviewed_at' => self::time($report->reviewed_at),
            'triaged_at' => self::time($report->triaged_at),
            'filed_at' => self::time($report->filed_at),
            'resolved_at' => self::time($report->resolved_at),
            'synced_at' => self::time($report->synced_at),
            'age_hours' => $report->age_hours,
            'overdue' => $report->overdue,
        ];
    }

    private static function time(?Carbon $time): ?string
    {
        return $time?->toIso8601String();
    }

    /**
     * @return array{type: string, id: string}|null
     */
    private static function morph(?string $type, ?string $id): ?array
    {
        return $type === null || $id === null ? null : ['type' => $type, 'id' => $id];
    }
}
