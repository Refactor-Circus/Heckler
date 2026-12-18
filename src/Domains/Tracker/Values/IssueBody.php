<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Values;

use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueBlockType;

/**
 * The body of an issue or comment, in no tracker's format. Each driver's
 * renderer turns it into its own (ADF for Jira, Markdown for Linear and
 * GitHub) and never interprets the text: customer text cannot become a
 * link, a mention or markup.
 *
 *     IssueBody::make()
 *         ->heading('Report')
 *         ->verbatim($redactedMessage)
 *         ->heading('Context')
 *         ->facts(['Reference' => 'FR-01J…', 'Organization' => null]);
 *
 * Immutable: each call returns a new body.
 */
final readonly class IssueBody
{
    /**
     * @param  list<IssueBlock>  $blocks
     */
    public function __construct(public array $blocks = []) {}

    public static function make(): self
    {
        return new self;
    }

    public function heading(string $text): self
    {
        return $this->with(new IssueBlock(IssueBlockType::Heading, text: $text));
    }

    public function paragraph(string $text): self
    {
        return $this->with(new IssueBlock(IssueBlockType::Paragraph, text: $text));
    }

    /**
     * Text shown exactly as written, in a code block: customer text goes
     * here.
     */
    public function verbatim(string $text): self
    {
        return $this->with(new IssueBlock(IssueBlockType::Verbatim, text: $text));
    }

    /**
     * Label => value pairs; a null value renders as "—".
     *
     * @param  array<string, ?string>  $facts
     */
    public function facts(array $facts): self
    {
        return $this->with(new IssueBlock(IssueBlockType::Facts, facts: $facts));
    }

    /**
     * @param  list<string>  $items
     */
    public function list(array $items): self
    {
        return $this->with(new IssueBlock(IssueBlockType::List, items: $items));
    }

    /**
     * This body followed by another's blocks.
     */
    public function append(self $body): self
    {
        return new self([...$this->blocks, ...$body->blocks]);
    }

    public function isEmpty(): bool
    {
        return $this->blocks === [];
    }

    /**
     * Every text of the body, one per line, for tests (and fakes) that must
     * check what was written without a renderer.
     */
    public function toPlainText(): string
    {
        $lines = [];

        foreach ($this->blocks as $block) {
            array_push($lines, ...match ($block->type) {
                IssueBlockType::Facts => array_map(
                    fn (string $label, ?string $value): string => $label.': '.($value ?? '—'),
                    array_keys($block->facts),
                    array_values($block->facts),
                ),
                IssueBlockType::List => $block->items,
                default => [$block->text],
            });
        }

        return implode("\n", $lines);
    }

    private function with(IssueBlock $block): self
    {
        return new self([...$this->blocks, $block]);
    }
}
