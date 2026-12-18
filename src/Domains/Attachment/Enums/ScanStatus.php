<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Enums;

/**
 * Where an attachment's malware scan stands. A stored file starts `pending`;
 * the host's scanner (Heckler::scanAttachmentsUsing()) settles it as
 * `clean`, `infected` or `error`, and with no scanner it is `unscanned`.
 */
enum ScanStatus: string
{
    case Pending = 'pending';
    case Clean = 'clean';
    case Infected = 'infected';
    case Unscanned = 'unscanned';
    case Error = 'error';

    /**
     * Whether the scan is over, whatever it found.
     */
    public function isSettled(): bool
    {
        return $this !== self::Pending;
    }

    /**
     * Whether the file may leave the inbox for the tracker: with
     * `require_clean_scan` on only a clean file, else any settled file that
     * is not infected.
     */
    public function isForwardable(bool $requireCleanScan): bool
    {
        return $requireCleanScan
            ? $this === self::Clean
            : in_array($this, [self::Clean, self::Unscanned, self::Error], true);
    }

    /**
     * The statuses a scanner may answer with.
     *
     * @return list<self>
     */
    public static function results(): array
    {
        return [self::Clean, self::Infected, self::Error];
    }
}
