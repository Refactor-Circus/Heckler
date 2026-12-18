<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Support;

/**
 * The name a file is shown by: the base name it was sent with, without
 * control or path characters, at most 120 characters. It is never used to
 * build a path; files are stored under a random one.
 */
final class AttachmentName
{
    public const int MAX_LENGTH = 120;

    public static function sanitise(string $name, string $extension): string
    {
        // Both separators, whatever system the client named it on.
        $base = (string) preg_replace('/^.*[\/\\\\]/u', '', $name);
        $base = (string) preg_replace('/[\p{C}<>:"|?*]+/u', '', $base);
        $base = trim($base, " .\t");

        if ($base === '') {
            $base = 'attachment'.($extension === '' ? '' : '.'.$extension);
        }

        if (mb_strlen($base) <= self::MAX_LENGTH) {
            return $base;
        }

        // Keep the extension when shortening.
        $suffix = $extension === '' ? '' : '.'.$extension;
        $stem = str_ends_with(strtolower($base), strtolower($suffix)) && $suffix !== '' ? mb_substr($base, 0, -mb_strlen($suffix)) : $base;

        return rtrim(mb_substr($stem, 0, self::MAX_LENGTH - mb_strlen($suffix)), ' .').$suffix;
    }
}
