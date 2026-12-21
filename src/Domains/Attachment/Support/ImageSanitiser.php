<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Support;

use GdImage;
use RefactorCircus\Heckler\Domains\Attachment\Exceptions\ImageSupportMissingException;

/**
 * Re-encodes an image with GD, so only its pixels survive: EXIF, GPS,
 * comments and any other metadata the client wrote are dropped.
 *
 * Whether GD is there is asked of this class, so a test can build one that
 * says it is not (`new ImageSanitiser(gdAvailable: false)`).
 */
final readonly class ImageSanitiser
{
    public function __construct(private ?bool $gdAvailable = null) {}

    public function isSupported(): bool
    {
        return $this->gdAvailable ?? (extension_loaded('gd') && function_exists('imagecreatefromstring'));
    }

    /**
     * The image re-encoded in its own format, or null when GD cannot read
     * it as that format.
     *
     * @throws ImageSupportMissingException
     */
    public function sanitise(string $bytes, string $mime): ?string
    {
        if (! $this->isSupported()) {
            throw ImageSupportMissingException::forStripping();
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            return null;
        }

        ob_start();

        try {
            $written = $this->encode($image, $mime);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $written && $output !== '' ? $output : null;
    }

    private function encode(GdImage $image, string $mime): bool
    {
        imagesavealpha($image, true);

        return match ($mime) {
            'image/png' => imagepng($image),
            'image/jpeg' => imagejpeg($image, null, 90),
            'image/webp' => function_exists('imagewebp') && imagewebp($image, null, 90),
            default => false,
        };
    }
}
