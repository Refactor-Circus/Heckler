<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;
use RefactorCircus\Heckler\Domains\Report\Actions\ForgetReporterAction;
use RefactorCircus\Heckler\Domains\Report\Console\Commands\Concerns\ResolvesReporter;

/**
 * `heckler:forget {id} {--type=}`: delete every report and attachment file
 * of a user (criterion 73, GDPR Art. 17) through ForgetReporterAction, and
 * say which tracker copies are queued for redaction and which the host
 * must clean up itself.
 */
final class ForgetCommand extends Command
{
    use ResolvesReporter;

    protected $signature = 'heckler:forget
        {id : The user\'s id}
        {--type= : The user\'s morph type (default: the morph class of auth.providers.users.model)}';

    protected $description = 'Delete a user\'s feedback reports and files, and redact what Heckler wrote to the tracker';

    public function handle(Repository $config, ForgetReporterAction $forget): int
    {
        $reporter = $this->reporter($config);

        if ($reporter === null) {
            return self::INVALID;
        }

        $result = $forget->execute($reporter);

        $this->components->info(sprintf('Deleted %d report(s) and %d attachment(s).', $result['reports'], $result['attachments']));

        if ($result['redaction_queued'] !== []) {
            $this->components->info('Queued for redaction in the tracker: '.implode(', ', $result['redaction_queued']).'.');
        }

        if ($result['left_for_host'] !== []) {
            $this->components->warn('Redact these issues in the tracker yourself: '.implode(', ', $result['left_for_host']).'.');
        }

        return self::SUCCESS;
    }
}
