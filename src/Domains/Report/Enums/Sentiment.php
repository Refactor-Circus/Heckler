<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Enums;

/**
 * How the reporter seems to feel, as triage reads it.
 */
enum Sentiment: string
{
    case Negative = 'negative';
    case Neutral = 'neutral';
    case Positive = 'positive';
}
