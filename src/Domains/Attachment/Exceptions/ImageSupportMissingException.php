<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Exceptions;

use RefactorCircus\Heckler\Exceptions\HecklerException;

/**
 * Attachments are on with `strip_metadata`, but PHP has no GD to re-encode
 * images with. Thrown at boot, so a missing extension never lets a
 * screenshot keep its EXIF and GPS data.
 */
final class ImageSupportMissingException extends HecklerException
{
    protected int $status = 500;

    public static function forStripping(): self
    {
        return new self('Heckler attachments strip image metadata by re-encoding with GD, but ext-gd is not loaded. Install ext-gd, or turn heckler.attachments.strip_metadata (HECKLER_ATTACHMENTS_STRIP_METADATA) off.');
    }
}
