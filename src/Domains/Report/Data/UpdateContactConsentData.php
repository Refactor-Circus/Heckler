<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for UpdateContactConsentAction: whether the reporter agrees to be
 * told when the report's status changes.
 */
final readonly class UpdateContactConsentData extends Data
{
    public function __construct(
        public bool $contactConsent,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'contact_consent' => ['required', 'boolean'],
        ];
    }
}
