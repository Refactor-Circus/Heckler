<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Values;

/**
 * A file to upload to an issue.
 */
final readonly class AttachmentUpload
{
    /**
     * @param  string  $name  the sanitised file name
     * @param  string  $mime  the type sniffed from the content
     * @param  resource  $stream  an open, readable stream of the content
     * @param  int  $size  in bytes
     */
    public function __construct(
        public string $name,
        public string $mime,
        public mixed $stream,
        public int $size,
    ) {}
}
