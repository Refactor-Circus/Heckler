<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Report\Actions\RetryReportAction;
use RefactorCircus\Heckler\Domains\Report\Enums\ReportStatus;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;

/**
 * `heckler:retry`: send reports back through the pipeline (criterion 89),
 * each through RetryReportAction. Name one report by its reference, or
 * pick every `--deferred`, `--failed` or `--stale` (a `triaging` or
 * `filing` report untouched for `pipeline.stale_after_minutes`) report;
 * the flags combine.
 */
final class RetryCommand extends Command
{
    protected $signature = 'heckler:retry
        {reference? : The reference of one report to retry}
        {--deferred : Retry every deferred report}
        {--failed : Retry every failed report}
        {--stale : Retry every report stuck in triaging or filing}';

    protected $description = 'Send deferred, failed or stuck feedback reports back through the pipeline';

    public function handle(Config $config, RetryReportAction $retry): int
    {
        $reference = $this->argument('reference');
        $reference = is_string($reference) && trim($reference) !== '' ? trim($reference) : null;

        if ($reference === null && ! $this->option('deferred') && ! $this->option('failed') && ! $this->option('stale')) {
            $this->components->error('Name a report, or pass --deferred, --failed or --stale.');

            return self::INVALID;
        }

        if ($reference !== null) {
            $report = ReportModel::query()->where('reference', $reference)->first();

            if ($report === null) {
                $this->components->error("No report has the reference {$reference}.");

                return self::FAILURE;
            }

            return $this->retry($retry, [$report]);
        }

        return $this->retry($retry, $this->selected($config)->orderBy('submitted_at')->orderBy('id')->get()->all());
    }

    /**
     * @return Builder<ReportModel>
     */
    private function selected(Config $config): Builder
    {
        $statuses = [];

        if ($this->option('deferred')) {
            $statuses[] = ReportStatus::Deferred;
        }

        if ($this->option('failed')) {
            $statuses[] = ReportStatus::Failed;
        }

        $minutes = $config->get('heckler.pipeline.stale_after_minutes', 15);
        $staleBefore = Carbon::now()->subMinutes(is_numeric($minutes) ? max(0, (int) $minutes) : 15);
        $stale = (bool) $this->option('stale');

        return ReportModel::query()->where(function (Builder $query) use ($statuses, $stale, $staleBefore): void {
            $query->whereIn('status', ReportStatus::values($statuses));

            if ($stale) {
                $query->orWhere(fn (Builder $inFlight): Builder => $inFlight
                    ->whereIn('status', ReportStatus::values([ReportStatus::Triaging, ReportStatus::Filing]))
                    ->where('updated_at', '<=', $staleBefore));
            }
        });
    }

    /**
     * @param  array<int, ReportModel>  $reports
     */
    private function retry(RetryReportAction $retry, array $reports): int
    {
        $retried = 0;
        $refused = 0;

        foreach ($reports as $report) {
            try {
                $retry->execute($report);
                $retried++;
            } catch (ValidationException $e) {
                $this->components->warn("{$report->reference}: {$e->getMessage()}");
                $refused++;
            }
        }

        $this->components->info(sprintf('Retried %d report(s)%s.', $retried, $refused > 0 ? sprintf('; %d could not be retried', $refused) : ''));

        return $refused > 0 ? self::FAILURE : self::SUCCESS;
    }
}
