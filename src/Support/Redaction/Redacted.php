<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Support\Redaction;

/**
 * Text after redaction, and how many things were taken out of it. The
 * count is all that is ever stored of what was found.
 */
final readonly class Redacted
{
    public function __construct(
        public string $text,
        public int $count,
    ) {}
}
