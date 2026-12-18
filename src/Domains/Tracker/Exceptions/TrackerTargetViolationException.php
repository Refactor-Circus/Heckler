<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Exceptions;

use RefactorCircus\Heckler\Domains\Tracker\Values\TrackerTarget;

/**
 * A write to an issue that is not in the configured target: absent, in
 * another project, or moved out. Nothing was written.
 */
final class TrackerTargetViolationException extends TrackerException
{
    protected int $status = 422;

    public function __construct(string $message, public readonly string $issueKey)
    {
        parent::__construct($message);
    }

    public static function forKey(string $key, TrackerTarget $target): self
    {
        return new self("Issue [{$key}] is not in the configured target [{$target->key}], so Heckler will not write to it.", $key);
    }

    public static function forComment(string $key, string $commentId): self
    {
        return new self("Comment [{$commentId}] is not a comment id the tracker gave, so Heckler will not write to issue [{$key}].", $key);
    }
}
