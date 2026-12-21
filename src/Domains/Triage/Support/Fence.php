<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage\Support;

/**
 * Marks untrusted text as data for the model (criterion 41): the text goes
 * between an opening and a closing tag, and any copy of either tag inside
 * it, in any case and spacing, is broken first, so the text cannot close
 * its fence early and speak as the prompt.
 */
final class Fence
{
    public const string REPORT = 'feedback_report';

    public const string ISSUE_SUMMARY = 'issue_summary';

    public static function wrap(string $tag, string $text): string
    {
        return '<'.$tag.'>'.self::neutralise($tag, $text).'</'.$tag.'>';
    }

    /**
     * The text with every `<tag` and `</tag` turned into `[tag` and `[/tag`.
     */
    public static function neutralise(string $tag, string $text): string
    {
        return (string) preg_replace('/<\s*(\/?)\s*'.preg_quote($tag, '/').'/iu', '[$1'.$tag, $text);
    }
}
