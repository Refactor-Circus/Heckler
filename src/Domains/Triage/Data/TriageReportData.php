<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for TriageReportAction: what the agent may see of a report (the
 * message, which the action redacts, the reporter's type and the page),
 * and the reference the events name it by. Nothing else of the report
 * reaches triage: no reporter, organization, metadata or attachments.
 */
final readonly class TriageReportData extends Data
{
    public function __construct(
        public string $message,
        public string $type,
        public ?string $page = null,
        public ?string $reference = null,
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'message' => ['required', 'string'],
            'type' => ['required', 'string', 'max:64'],
            'page' => ['nullable', 'string', 'max:2048'],
            'reference' => ['nullable', 'string', 'max:64'],
        ];
    }
}
