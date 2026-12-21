<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;

/**
 * A stored screenshot awaiting its scan. The row only: no file is written.
 *
 * @extends Factory<AttachmentModel>
 */
final class AttachmentModelFactory extends Factory
{
    protected $model = AttachmentModel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'report_id' => strtolower((string) Str::ulid()),
            'disk' => 'local',
            'path' => 'heckler/attachments/'.Str::random(40).'.png',
            'name' => 'screenshot.png',
            'mime' => 'image/png',
            'size' => 2048,
            'sha256' => hash('sha256', Str::random(32)),
            'width' => 1280,
            'height' => 800,
            'scan_status' => ScanStatus::Pending,
        ];
    }

    public function clean(): static
    {
        return $this->state(fn (): array => ['scan_status' => ScanStatus::Clean, 'scanned_at' => Carbon::now()]);
    }

    public function infected(): static
    {
        return $this->state(fn (): array => ['scan_status' => ScanStatus::Infected, 'scanned_at' => Carbon::now()]);
    }
}
