<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Console\Commands;

use Illuminate\Console\Command;

class HecklerCommand extends Command
{
    /**
     * The command signature.
     */
    protected $signature = 'heckler:placeholder';

    /**
     * The command description.
     */
    protected $description = 'Placeholder Artisan command shipped by the package heckler.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->line('Heckler placeholder command executed.');

        return self::SUCCESS;
    }
}
