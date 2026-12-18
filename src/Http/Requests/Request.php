<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Http\Requests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Support\Authorization\HecklerAbilities;
use RefactorCircus\Keystone\Http\Requests\Request as KeystoneRequest;

/**
 * Base of Heckler's HTTP requests: Keystone's, with the checks and the
 * lookups every domain shares. A report always belongs to someone, so
 * every request needs a signed-in user, even while authorization is off.
 */
abstract class Request extends KeystoneRequest
{
    private ?ReportModel $resolvedReport = null;

    public function authorize(): bool
    {
        return $this->user() !== null && parent::authorize();
    }

    /**
     * Whether the caller holds the ability configured under
     * `heckler.abilities.{key}`; everyone does while authorization is off.
     */
    protected function holds(string $key): bool
    {
        return $this->authorizer()->allows($this->user(), HecklerAbilities::name($key));
    }

    /**
     * The report the route names by its reference, when the caller may see it. Anyone else
     * gets the same 404 as for a reference that does not exist, so
     * references cannot be probed.
     */
    protected function visibleReport(): ReportModel
    {
        if ($this->resolvedReport !== null) {
            return $this->resolvedReport;
        }

        $report = $this->route('report');

        if (! $report instanceof ReportModel) {
            $report = ReportModel::query()->where('reference', is_string($report) ? $report : '')->first();
        }

        if ($report === null || ! $this->allows('view', $report)) {
            throw (new ModelNotFoundException)->setModel(ReportModel::class);
        }

        return $this->resolvedReport = $report;
    }
}
