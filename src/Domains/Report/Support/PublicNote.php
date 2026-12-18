<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Support;

use Illuminate\Contracts\Config\Repository;
use RefactorCircus\Heckler\Support\Redaction\Redactor;

/**
 * An admin's public note as it is stored: trimmed, null when blank, and
 * redacted while `redaction.at_rest` is on. It is the only free text a
 * reporter is ever sent.
 */
final readonly class PublicNote
{
    public const int MAX_LENGTH = 500;

    public function __construct(
        private Repository $config,
        private Redactor $redactor,
    ) {}

    public function prepare(?string $note): ?string
    {
        $note = $note === null ? '' : trim($note);

        if ($note === '') {
            return null;
        }

        return (bool) $this->config->get('heckler.redaction.at_rest', false)
            ? $this->redactor->redact($note, 'public_note')->text
            : $note;
    }
}
