<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Console\Commands;

use Illuminate\Console\Command;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/**
 * `heckler:prune`: Laravel's model pruning for Heckler's two models
 * (criterion 10). Reports past `heckler.retention.days` go with their
 * attachments and files; attachments past `retention.attachment_days` go
 * sooner. Schedule it daily.
 */
final class PruneCommand extends Command
{
    protected $signature = 'heckler:prune
        {--chunk=1000 : How many rows to delete at a time}';

    protected $description = 'Delete feedback reports and attachment files past their retention';

    public function handle(): int
    {
        $chunk = $this->option('chunk');

        return $this->call('model:prune', [
            // Reports first: their attachments go with them.
            '--model' => [ReportModel::class, AttachmentModel::class],
            '--chunk' => is_numeric($chunk) && (int) $chunk > 0 ? (int) $chunk : 1000,
        ]);
    }
}
