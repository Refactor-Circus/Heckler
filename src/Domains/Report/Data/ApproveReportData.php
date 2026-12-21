<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Data;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Validation\Rule;
use RefactorCircus\Heckler\Domains\Report\Enums\Priority;
use RefactorCircus\Heckler\Domains\Report\Enums\TriageOutcome;
use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ApproveReportAction: what the reviewer changes before the
 * report is filed. Anything left null keeps what triage recorded.
 *
 * A `duplicate` decision names the issue key in `duplicate_of`. It need
 * not be one triage found, but filing verifies it like any other: in the
 * target and open, else the report is filed as new.
 */
final readonly class ApproveReportData extends Data
{
    public function __construct(
        public ?string $type = null,
        public ?string $summary = null,
        public ?Priority $priority = null,
        public ?TriageOutcome $decision = null,
        public ?string $duplicateOf = null,
        public ?string $publicNote = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $types = array_keys((array) app(Repository::class)->get('heckler.types', []));

        return [
            'type' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', $types)],
            'summary' => ['sometimes', 'nullable', 'string', 'max:255'],
            'priority' => ['sometimes', 'nullable', Rule::enum(Priority::class)],
            'decision' => ['sometimes', 'nullable', Rule::enum(TriageOutcome::class)],
            'duplicate_of' => ['nullable', 'required_if:decision,duplicate', 'prohibited_unless:decision,duplicate', 'string', 'max:191', 'regex:/^[A-Za-z0-9][A-Za-z0-9_.\/#-]*$/'],
            'public_note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
