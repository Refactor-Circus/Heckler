<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Values;

use InvalidArgumentException;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;

/**
 * What the host's scanner found in one attachment: clean, infected or an
 * error. The Heckler::scanAttachmentsUsing() closure returns one.
 */
final readonly class ScanResult
{
    public function __construct(public ScanStatus $status)
    {
        if (! in_array($status, ScanStatus::results(), true)) {
            throw new InvalidArgumentException("A scan result is clean, infected or error, not [{$status->value}].");
        }
    }

    public static function clean(): self
    {
        return new self(ScanStatus::Clean);
    }

    public static function infected(): self
    {
        return new self(ScanStatus::Infected);
    }

    public static function error(): self
    {
        return new self(ScanStatus::Error);
    }
}
