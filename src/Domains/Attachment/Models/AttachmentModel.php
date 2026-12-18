<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Models;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Events\ModelsPruned;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Heckler\Database\Factories\AttachmentModelFactory;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;

/**
 * A file sent with a feedback report: a screenshot, or an opt-in PDF or
 * text file. The file is on the private disk the row names, under a random
 * path; `name` is the sanitised name it was sent with.
 *
 * @property string $id
 * @property string $report_id
 * @property string $disk
 * @property string $path
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property string $sha256
 * @property int|null $width
 * @property int|null $height
 * @property ScanStatus $scan_status
 * @property Carbon|null $scanned_at
 * @property string|null $tracker_attachment_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ReportModel|null $report
 */
final class AttachmentModel extends Model
{
    use DispatchesModelEvents;

    /** @use HasFactory<AttachmentModelFactory> */
    use HasFactory;

    use HasUlids;
    use MassPrunable;

    protected $guarded = ['id'];

    /**
     * A new row has not been scanned yet.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'scan_status' => 'pending',
    ];

    public function getTable(): string
    {
        return Tables::name('attachments');
    }

    public function getConnectionName(): ?string
    {
        return $this->connection === null ? Tables::connection() : parent::getConnectionName();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'scan_status' => ScanStatus::class,
            'scanned_at' => 'datetime',
        ];
    }

    /**
     * The report the file was sent with.
     *
     * @return BelongsTo<ReportModel, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(ReportModel::class, 'report_id');
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    /**
     * The file's bytes, or null when it is gone from the disk.
     */
    public function contents(): ?string
    {
        return Storage::disk($this->disk)->get($this->path);
    }

    /**
     * Attachments older than `heckler.retention.attachment_days`, whose
     * files go sooner than their report. Null keeps them all; 0 prunes every
     * one.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        $days = app(Repository::class)->get('heckler.retention.attachment_days', 30);

        if (! is_numeric($days)) {
            return self::query()->whereNull($this->getKeyName());
        }

        return self::query()->where('created_at', '<=', Carbon::now()->subDays(max(0, (int) $days)));
    }

    /**
     * Mass pruning deletes rows without hydrating them, so the files would
     * stay on the disk with nothing pointing at them. Each chunk's files go
     * first, then its rows.
     */
    public function pruneAll(int $chunkSize = 1000): int
    {
        $total = 0;

        do {
            $count = self::purgeChunk($this->prunable(), $chunkSize);
            $total += $count;

            if ($count > 0) {
                event(new ModelsPruned(self::class, $total));
            }
        } while ($count === $chunkSize);

        return $total;
    }

    /**
     * Delete every attachment the query matches, files first, then rows.
     * What removes a report (pruning, erasure) removes its attachments with
     * this, as there is no foreign key to cascade.
     *
     * @param  Builder<self>  $query
     */
    public static function purge(Builder $query, int $chunkSize = 1000): int
    {
        $total = 0;

        do {
            $count = self::purgeChunk(clone $query, $chunkSize);
            $total += $count;
        } while ($count === $chunkSize);

        return $total;
    }

    /**
     * @param  Builder<self>  $query
     */
    private static function purgeChunk(Builder $query, int $chunkSize): int
    {
        $attachments = $query->orderBy('id')->limit($chunkSize)->get(['id', 'disk', 'path']);

        if ($attachments->isEmpty()) {
            return 0;
        }

        foreach ($attachments->groupBy('disk') as $disk => $onDisk) {
            Storage::disk((string) $disk)->delete($onDisk->pluck('path')->map(fn (mixed $path): string => (string) $path)->all());
        }

        return (int) self::query()->whereKey($attachments->modelKeys())->toBase()->delete();
    }

    protected static function newFactory(): AttachmentModelFactory
    {
        return AttachmentModelFactory::new();
    }
}
