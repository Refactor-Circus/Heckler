<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Rendering;

use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueBlockType;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBlock;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;

/**
 * Renders an IssueBody as an Atlassian Document Format document for Jira.
 *
 * It never interprets the text: every inline node is a plain `text` node
 * with no marks, so nothing a reporter wrote becomes a link, a mention or
 * formatting. Verbatim text becomes a `codeBlock`; an empty text gives no
 * node at all (Jira refuses empty text nodes); a null fact renders as "—".
 */
final class AdfRenderer
{
    public const string NONE = '—';

    /**
     * @return array{type: 'doc', version: 1, content: list<array<string, mixed>>}
     */
    public static function render(IssueBody $body): array
    {
        $content = [];

        foreach ($body->blocks as $block) {
            array_push($content, ...self::block($block));
        }

        return ['type' => 'doc', 'version' => 1, 'content' => $content];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function block(IssueBlock $block): array
    {
        return match ($block->type) {
            IssueBlockType::Heading => self::nodeWithText(['type' => 'heading', 'attrs' => ['level' => 3]], self::line($block->text)),
            IssueBlockType::Paragraph => self::paragraphs($block->text),
            IssueBlockType::Verbatim => self::nodeWithText(['type' => 'codeBlock'], self::multiline($block->text)),
            IssueBlockType::Facts => self::bulletList(array_map(
                fn (string $label, ?string $value): string => self::line($label).': '.(self::line($value ?? '') === '' ? self::NONE : self::line((string) $value)),
                array_keys($block->facts),
                array_values($block->facts),
            )),
            IssueBlockType::List => self::bulletList(array_map(self::line(...), $block->items)),
        };
    }

    /**
     * One paragraph per non-empty line, since a text node carries no line
     * breaks of its own.
     *
     * @return list<array<string, mixed>>
     */
    private static function paragraphs(string $text): array
    {
        $paragraphs = [];

        foreach (explode("\n", self::multiline($text)) as $line) {
            array_push($paragraphs, ...self::nodeWithText(['type' => 'paragraph'], self::line($line)));
        }

        return $paragraphs;
    }

    /**
     * @param  list<string>  $items
     * @return list<array<string, mixed>>
     */
    private static function bulletList(array $items): array
    {
        $listItems = [];

        foreach ($items as $item) {
            foreach (self::nodeWithText(['type' => 'paragraph'], $item) as $paragraph) {
                $listItems[] = ['type' => 'listItem', 'content' => [$paragraph]];
            }
        }

        return $listItems === [] ? [] : [['type' => 'bulletList', 'content' => $listItems]];
    }

    /**
     * The node holding one text node, or nothing when the text is empty.
     *
     * @param  array<string, mixed>  $node
     * @return list<array<string, mixed>>
     */
    private static function nodeWithText(array $node, string $text): array
    {
        if ($text === '') {
            return [];
        }

        return [[...$node, 'content' => [['type' => 'text', 'text' => $text]]]];
    }

    /**
     * The text on one line, without control characters.
     */
    private static function line(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', self::multiline($text)));
    }

    /**
     * The text with its line breaks normalised and every other control
     * character removed.
     */
    private static function multiline(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    }
}
