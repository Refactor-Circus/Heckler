<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;
use RefactorCircus\Heckler\Domains\Report\Actions\ExportReporterAction;
use RefactorCircus\Heckler\Domains\Report\Console\Commands\Concerns\ResolvesReporter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `heckler:export {id} {--type=}`: write, as JSON on standard output,
 * every report a user sent with the fields they see and their attachments'
 * metadata, for an access or portability request (criterion 73, GDPR
 * Art. 15 and 20). Through ExportReporterAction.
 */
final class ExportCommand extends Command
{
    use ResolvesReporter;

    protected $signature = 'heckler:export
        {id : The user\'s id}
        {--type= : The user\'s morph type (default: the morph class of auth.providers.users.model)}';

    protected $description = 'Export a user\'s feedback reports as JSON';

    public function handle(Repository $config, ExportReporterAction $export): int
    {
        $reporter = $this->reporter($config);

        if ($reporter === null) {
            return self::INVALID;
        }

        $this->output->writeln((string) json_encode(
            $export->execute($reporter),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ), OutputInterface::OUTPUT_RAW);

        return self::SUCCESS;
    }
}
