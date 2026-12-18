<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Enums;

/**
 * The kinds of block an IssueBody is made of.
 */
enum IssueBlockType: string
{
    case Heading = 'heading';
    case Paragraph = 'paragraph';
    case Verbatim = 'verbatim';
    case Facts = 'facts';
    case List = 'list';
}
