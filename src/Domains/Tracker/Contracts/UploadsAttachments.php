<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Contracts;

use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerTargetViolationException;
use RefactorCircus\Heckler\Domains\Tracker\Values\AttachmentUpload;

/**
 * A tracker that can attach a file to an issue.
 */
interface UploadsAttachments
{
    /**
     * Upload the file, returning the vendor's attachment id.
     *
     * @throws TrackerTargetViolationException when the issue is not in the target
     */
    public function attach(string $key, AttachmentUpload $file): string;
}
