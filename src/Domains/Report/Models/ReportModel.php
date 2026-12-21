<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\ModelsPruned;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RefactorCircus\Heckler\Database\Factories\ReportModelFactory;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Enums\Flag;
use RefactorCircus\Heckler\Domains\Report\Enums\Priority;
use RefactorCircus\Heckler\Domains\Report\Enums\PublicStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Enums\Sentiment;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Heckler\Domains\Report\Exceptions\InvalidStatusTransitionException;
use RefactorCircus\Heckler\Domains\Report\Support\PublicStatusResolver;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueResolution;
use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueStateCategory;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * One piece of feedback: what a signed-in user said, where they were, what
 * triage made of it and the issue it was filed as.
 *
 * Its status only moves as `ReportStatus::canTransitionTo()` allows, and
 * its public status is derived on every save (PublicStatusResolver). Jobs
 * that race for a report move it with `claim()`, a conditional update.
 *
 * @property string $id
 * @property string $reference
 * @property string $idempotency_key
 * @property string $user_type
 * @property string $user_id
 * @property string|null $organization_type
 * @property string|null $organization_id
 * @property string $type
 * @property string|null $suggested_type
 * @property Sentiment|null $sentiment
 * @property Priority|null $priority
 * @property Flag|null $flag
 * @property string $surface
 * @property string|null $server
 * @property string|null $page
 * @property string|null $user_agent
 * @property array<string, string>|null $metadata
 * @property string $message
 * @property string $message_hash
 * @property int $redactions
 * @property bool $contact_consent
 * @property Carbon|null $contact_consent_at
 * @property ReportStatus $status
 * @property int $attempts
 * @property string|null $last_error
 * @property array{outcome: string, duplicate_of: string|null, related_to: string|null, by: string}|null $decision
 * @property TriageOutcome|null $outcome
 * @property string|null $tracker
 * @property string|null $issue_id
 * @property string|null $issue_key
 * @property string|null $issue_url
 * @property string|null $related_key
 * @property string|null $issue_comment_id
 * @property IssueStateCategory|null $issue_state
 * @property IssueResolution|null $issue_resolution
 * @property PublicStatus $public_status
 * @property string|null $public_note
 * @property list<string>|null $notified_statuses
 * @property string|null $summary
 * @property string|null $reasoning
 * @property string|null $reviewed_by_type
 * @property string|null $reviewed_by_id
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $triaged_at
 * @property Carbon|null $filed_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int $age_hours
 * @property-read bool $overdue
 * @property-read Collection<int, AttachmentModel> $attachments
 */
final class ReportModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<ReportModelFactory> */
    use HasFactory;

    use HasUlids;
    use MassPrunable;

    protected $guarded = ['id'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'received',
        'public_status' => 'received',
        'attempts' => 0,
        'redactions' => 0,
        'contact_consent' => false,
    ];

    public function getTable(): string
    {
        return Tables::name('reports');
    }

    public function getConnectionName(): ?string
    {
        return $this->connection === null ? Tables::connection() : parent::getConnectionName();
    }

    /**
     * URLs name a report by its reference, never its ULID.
     */
    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sentiment' => Sentiment::class,
            'priority' => Priority::class,
            'flag' => Flag::class,
            'metadata' => 'array',
            'redactions' => 'integer',
            'contact_consent' => 'boolean',
            'contact_consent_at' => 'datetime',
            'status' => ReportStatus::class,
            'attempts' => 'integer',
            'decision' => 'array',
            'outcome' => TriageOutcome::class,
            'issue_state' => IssueStateCategory::class,
            'issue_resolution' => IssueResolution::class,
            'public_status' => PublicStatus::class,
            'notified_statuses' => 'array',
            'reviewed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'triaged_at' => 'datetime',
            'filed_at' => 'datetime',
            'resolved_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * Every save checks the status move and derives the public status.
     */
    protected static function booted(): void
    {
        self::updating(function (self $report): void {
            $from = $report->getOriginal('status');

            if ($report->isDirty('status') && $from instanceof ReportStatus && ! $from->canTransitionTo($report->status)) {
                throw InvalidStatusTransitionException::between($from, $report->status);
            }
        });

        self::saving(function (self $report): void {
            $report->public_status = app(PublicStatusResolver::class)->forReport($report);
        });
    }

    /**
     * The files sent with the report.
     *
     * @return HasMany<AttachmentModel, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(AttachmentModel::class, 'report_id');
    }

    /**
     * Move the report to `$to` only if it is still in one of `$from`, by one
     * conditional update, so two jobs or a job and an admin never both win.
     * The public status moves with it. Returns false when the report had
     * already moved on (0 rows affected); on true the model is refreshed.
     *
     * Every `$from` must be allowed to move to `$to`.
     *
     * @param  ReportStatus|list<ReportStatus>  $from
     * @param  array<string, mixed>  $attributes  more columns to set in the same update: raw values,
     *                                            enums and arrays (stored as JSON) allowed
     *
     * @throws InvalidStatusTransitionException
     */
    public function claim(ReportStatus|array $from, ReportStatus $to, array $attributes = [], bool $countAttempt = false): bool
    {
        $from = is_array($from) ? $from : [$from];

        foreach ($from as $status) {
            if (! $status->canTransitionTo($to)) {
                throw InvalidStatusTransitionException::between($status, $to);
            }
        }

        $values = [
            ...array_map(fn (mixed $value): mixed => is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value, $attributes),
            'status' => $to,
            'public_status' => app(PublicStatusResolver::class)->forReport((clone $this)->forceFill($attributes), $to),
        ];

        $query = self::query()->whereKey($this->getKey())->whereIn('status', ReportStatus::values($from));
        $affected = $countAttempt ? $query->increment('attempts', 1, $values) : $query->update($values);

        if ($affected !== 1) {
            return false;
        }

        $this->refresh();

        return true;
    }

    /**
     * A new public reference: `heckler.reference_prefix` (default `FR-`)
     * and a ULID, at most 40 characters.
     */
    public static function newReference(): string
    {
        $prefix = app(Repository::class)->get('heckler.reference_prefix', 'FR-');

        return Str::limit(is_string($prefix) ? $prefix : 'FR-', 14, '').Str::ulid();
    }

    /**
     * The SHA-256 of a message as the repeat guard compares it: lower case,
     * whitespace squished.
     */
    public static function hashMessage(string $message): string
    {
        return hash('sha256', Str::lower(Str::squish($message)));
    }

    /**
     * The reporter's plain morph: the model's morph class and key, or the
     * class and auth identifier of a user that is no Eloquent model.
     *
     * @return array{type: string, id: string}
     */
    public static function morphOf(Authenticatable $user): array
    {
        if ($user instanceof Model) {
            return ['type' => $user->getMorphClass(), 'id' => (string) $user->getKey()];
        }

        $id = $user->getAuthIdentifier();

        return ['type' => $user::class, 'id' => is_scalar($id) ? (string) $id : ''];
    }

    /**
     * Whether the user sent this report.
     */
    public function isOwnedBy(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        $morph = self::morphOf($user);

        return $this->user_type === $morph['type'] && $this->user_id === $morph['id'];
    }

    /**
     * The user who sent the report, read now through the morph map; null
     * when they are gone or are not an Eloquent model.
     */
    public function findReporter(): ?Authenticatable
    {
        $class = Relation::getMorphedModel($this->user_type) ?? $this->user_type;

        if (! is_a($class, Model::class, true)) {
            return null;
        }

        $user = $class::query()->find($this->user_id);

        return $user instanceof Authenticatable ? $user : null;
    }

    /**
     * The reports the user sent.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ownedBy(Builder $query, Authenticatable $user): void
    {
        $morph = self::morphOf($user);

        $query->where('user_type', $morph['type'])->where('user_id', $morph['id']);
    }

    /**
     * Reports waiting for action longer than `sla.review_hours` (or, with
     * false, every other report).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function whereOverdue(Builder $query, bool $overdue = true): void
    {
        $condition = function (Builder $query): void {
            $query->whereIn('status', ReportStatus::values(ReportStatus::awaitingAction()))
                ->where('submitted_at', '<', Carbon::now()->subHours(self::reviewHours()));
        };

        $overdue ? $query->where($condition) : $query->whereNot($condition);
    }

    /**
     * Reports submitted more than the given number of hours ago.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function olderThanHours(Builder $query, int $hours): void
    {
        $query->where('submitted_at', '<', Carbon::now()->subHours(max(0, $hours)));
    }

    /**
     * Whole hours since the report was submitted.
     *
     * @return Attribute<int, never>
     */
    protected function ageHours(): Attribute
    {
        return Attribute::get(fn (): int => $this->submitted_at === null
            ? 0
            : (int) floor($this->submitted_at->diffInMinutes(Carbon::now(), true) / 60));
    }

    /**
     * Whether the report has waited for action longer than
     * `sla.review_hours` (criterion 32).
     *
     * @return Attribute<bool, never>
     */
    protected function overdue(): Attribute
    {
        return Attribute::get(fn (): bool => in_array($this->status, ReportStatus::awaitingAction(), true)
            && $this->submitted_at !== null
            && $this->submitted_at->lt(Carbon::now()->subHours(self::reviewHours())));
    }

    /**
     * Reports past `heckler.retention.days`: those resting in `dismissed`,
     * `resolved` or `filed` older than that, and any report older than
     * twice that. Null keeps everything; 0 prunes the resting ones at once
     * (and nothing else).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $days = app(Repository::class)->get('heckler.retention.days', 180);

        if (! is_numeric($days)) {
            return self::query()->whereNull($this->getKeyName());
        }

        $days = max(0, (int) $days);
        $now = Carbon::now();

        return self::query()->where(function (Builder $query) use ($days, $now): void {
            $query->where(fn (Builder $resting): Builder => $resting
                ->whereIn('status', ReportStatus::values(ReportStatus::resting()))
                ->where('created_at', '<=', $now->copy()->subDays($days)));

            if ($days > 0) {
                $query->orWhere('created_at', '<=', $now->copy()->subDays($days * 2));
            }
        });
    }

    /**
     * Mass pruning deletes rows without hydrating them, so the `pruning()`
     * hook never runs: each chunk's attachments (files first) go, then its
     * reports.
     */
    public function pruneAll(int $chunkSize = 1000): int
    {
        $total = 0;

        do {
            $ids = $this->prunable()->orderBy('id')->limit($chunkSize)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

            if ($ids === []) {
                break;
            }

            AttachmentModel::purge(AttachmentModel::query()->whereIn('report_id', $ids));
            $count = (int) self::query()->whereKey($ids)->toBase()->delete();
            $total += $count;

            event(new ModelsPruned(self::class, $total));
        } while (count($ids) === $chunkSize);

        return $total;
    }

    private static function reviewHours(): int
    {
        $hours = app(Repository::class)->get('heckler.sla.review_hours', 72);

        return is_numeric($hours) ? max(0, (int) $hours) : 72;
    }

    protected static function newFactory(): ReportModelFactory
    {
        return ReportModelFactory::new();
    }
}
