<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Support;

/**
 * The organization a reporter belongs to, as the host's
 * `Heckler::organizationUsing()` hook resolves it: a plain morph (type and
 * id, never a foreign key) and a display name for the tracker.
 */
final readonly class Organization
{
    public function __construct(
        public string $type,
        public string $id,
        public ?string $name = null,
    ) {}
}
