<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Mcp\Requests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Support\Authorization\HecklerAbilities;
use RefactorCircus\Keystone\Mcp\Requests\Request as KeystoneRequest;

/**
 * Base of Heckler's MCP requests: Keystone's, with the checks and the
 * lookups every domain shares. A report always belongs to someone, so
 * every call needs a signed-in user, even while authorization is off.
 */
abstract class Request extends KeystoneRequest
{
    private ?ReportModel $resolvedReport = null;

    protected function authorize(): bool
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
     * The report the `report` argument names by its reference, when the
     * caller may see it. Anyone else is told it was not found, as for a
     * reference that does not exist.
     */
    protected function visibleReport(): ReportModel
    {
        if ($this->resolvedReport !== null) {
            return $this->resolvedReport;
        }

        $reference = $this->get('report');
        $report = ReportModel::query()->where('reference', is_string($reference) ? $reference : '')->first();

        if ($report === null || ! $this->allows('view', $report)) {
            throw (new ModelNotFoundException)->setModel(ReportModel::class);
        }

        return $this->resolvedReport = $report;
    }
}
