<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Rendering;

use RefactorCircus\Heckler\Domains\Tracker\Enums\IssueBlockType;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBlock;
use RefactorCircus\Heckler\Domains\Tracker\Values\IssueBody;

/**
 * Renders an IssueBody as Markdown, for the Linear and GitHub drivers.
 *
 * It never interprets the text. Verbatim text goes in a fence longer than
 * any run of backticks inside it, so it cannot close the fence. Every other
 * text is escaped: HTML (`<`, `>`, `&`) as entities, Markdown syntax with a
 * backslash, `@mentions` and `#123` references broken with a zero-width
 * joiner so they notify and link nobody. A null fact renders as "—".
 */
final class MarkdownRenderer
{
    public const string NONE = '—';

    private const string JOINER = "\u{200D}";

    public static function render(IssueBody $body): string
    {
        $blocks = [];

        foreach ($body->blocks as $block) {
            $rendered = self::block($block);

            if ($rendered !== '') {
                $blocks[] = $rendered;
            }
        }

        return implode("\n\n", $blocks);
    }

    /**
     * Text made inert: no HTML, no Markdown, no mention, no reference.
     */
    public static function escape(string $text): string
    {
        $text = htmlspecialchars(self::line($text), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $text = (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|~])/', '\\\\$1', $text);
        $text = (string) preg_replace('/@(?=[\p{L}\p{N}_-])/u', '@'.self::JOINER, $text);

        return (string) preg_replace('/#(?=\p{N})/u', '#'.self::JOINER, $text);
    }

    /**
     * The text in a fence of backticks longer than any run inside it (at
     * least three).
     */
    public static function fence(string $text): string
    {
        $text = self::multiline($text);
        $longest = 0;
        preg_match_all('/`+/', $text, $runs);

        foreach ($runs[0] as $run) {
            $longest = max($longest, strlen($run));
        }

        $fence = str_repeat('`', max(3, $longest + 1));

        return $fence."text\n".$text."\n".$fence;
    }

    private static function block(IssueBlock $block): string
    {
        return match ($block->type) {
            IssueBlockType::Heading => self::line($block->text) === '' ? '' : '### '.self::escape($block->text),
            IssueBlockType::Paragraph => implode("\n\n", array_values(array_filter(
                array_map(self::escape(...), explode("\n", self::multiline($block->text))),
                fn (string $line): bool => $line !== '',
            ))),
            IssueBlockType::Verbatim => trim($block->text) === '' ? '' : self::fence($block->text),
            IssueBlockType::Facts => self::bullets(array_map(
                fn (string $label, ?string $value): string => self::escape($label).': '.(self::line($value ?? '') === '' ? self::NONE : self::escape((string) $value)),
                array_keys($block->facts),
                array_values($block->facts),
            )),
            IssueBlockType::List => self::bullets(array_map(self::escape(...), $block->items)),
        };
    }

    /**
     * @param  list<string>  $items
     */
    private static function bullets(array $items): string
    {
        return implode("\n", array_map(
            fn (string $item): string => '- '.$item,
            array_values(array_filter($items, fn (string $item): bool => $item !== '')),
        ));
    }

    private static function line(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', self::multiline($text)));
    }

    private static function multiline(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    }
}
