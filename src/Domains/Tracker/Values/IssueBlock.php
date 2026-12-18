<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Values;

use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueBlockType;

/**
 * One block of an IssueBody: a heading, a paragraph or a verbatim text
 * (`text`), facts (`facts`, label => value, null for none) or a list
 * (`items`).
 */
final readonly class IssueBlock
{
    /**
     * @param  array<string, ?string>  $facts
     * @param  list<string>  $items
     */
    public function __construct(
        public IssueBlockType $type,
        public string $text = '',
        public array $facts = [],
        public array $items = [],
    ) {}
}
