<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for ExportReporterAction and ForgetReporterAction: the reporter's
 * plain morph, as reports store it (`user_type`, `user_id`). The user need
 * not exist any more: erasure must work for an account already deleted.
 */
final readonly class ReporterData extends Data
{
    public function __construct(
        public string $userType,
        public string $userId,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'user_type' => ['required', 'string', 'max:191'],
            'user_id' => ['required', 'string', 'max:191'],
        ];
    }
}
