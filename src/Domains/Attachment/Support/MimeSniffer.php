<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Support;

use finfo;

/**
 * What a file is, read from its bytes: the name it was sent with and the
 * type its client claims are not evidence. A file is accepted only when
 * its sniffed type is one of the allowed `attachments.mimes` and its
 * extension is one that type uses. SVG and HTML are never accepted, even
 * when a host lists them.
 */
final class MimeSniffer
{
    /**
     * Each type `attachments.mimes` may name, with its MIME type and the
     * extensions it may carry.
     *
     * @var array<string, array{mime: string, extensions: list<string>}>
     */
    public const array TYPES = [
        'png' => ['mime' => 'image/png', 'extensions' => ['png']],
        'jpeg' => ['mime' => 'image/jpeg', 'extensions' => ['jpg', 'jpeg']],
        'webp' => ['mime' => 'image/webp', 'extensions' => ['webp']],
        'pdf' => ['mime' => 'application/pdf', 'extensions' => ['pdf']],
        'txt' => ['mime' => 'text/plain', 'extensions' => ['txt']],
    ];

    /**
     * Types that run script in a browser: never stored, whatever the config.
     *
     * @var list<string>
     */
    public const array NEVER = ['image/svg+xml', 'text/html', 'application/xhtml+xml', 'text/xml', 'application/xml'];

    /**
     * The MIME type the content is.
     */
    public function sniff(string $bytes): string
    {
        return (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    }

    /**
     * The MIME type of an acceptable file, or null when the content is not
     * one of the allowed types or the extension does not match it.
     *
     * @param  array<array-key, mixed>  $allowed  the `attachments.mimes` tokens
     */
    public function accept(string $bytes, string $extension, array $allowed): ?string
    {
        $mime = $this->sniff($bytes);

        if (in_array($mime, self::NEVER, true)) {
            return null;
        }

        $extension = strtolower($extension);

        foreach (self::allowedTypes($allowed) as $type) {
            if ($type['mime'] === $mime && in_array($extension, $type['extensions'], true)) {
                return $mime;
            }
        }

        return null;
    }

    /**
     * The extensions the allowed types may carry, for the upload rules.
     *
     * @param  array<array-key, mixed>  $allowed
     * @return list<string>
     */
    public static function extensions(array $allowed): array
    {
        return array_merge(...array_map(
            fn (array $type): array => $type['extensions'],
            array_values(self::allowedTypes($allowed)),
        ));
    }

    /**
     * The known types among the configured tokens.
     *
     * @param  array<array-key, mixed>  $allowed
     * @return array<string, array{mime: string, extensions: list<string>}>
     */
    private static function allowedTypes(array $allowed): array
    {
        $tokens = array_map(strtolower(...), array_filter($allowed, is_string(...)));

        return array_intersect_key(self::TYPES, array_flip($tokens));
    }
}
