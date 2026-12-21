<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Console\Commands\Concerns;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Heckler\Domains\Report\Data\ReporterData;

/**
 * The reporter a privacy command names: `{id}` and `--type`, which
 * defaults to the morph class of `auth.providers.users.model`.
 */
trait ResolvesReporter
{
    private function reporter(Repository $config): ?ReporterData
    {
        $id = $this->argument('id');
        $type = $this->option('type');

        if (! is_string($type) || trim($type) === '') {
            $model = $config->get('auth.providers.users.model');
            $type = is_string($model) && is_a($model, Model::class, true) ? (new $model)->getMorphClass() : null;
        }

        if (trim($id) === '' || ! is_string($type)) {
            $this->components->error('Name the user by id, and by --type when auth.providers.users.model is not set.');

            return null;
        }

        try {
            return ReporterData::from(['user_type' => trim($type), 'user_id' => trim($id)]);
        } catch (ValidationException $e) {
            $this->components->error($e->getMessage());

            return null;
        }
    }
}
