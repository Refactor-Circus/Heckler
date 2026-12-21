<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Exceptions;

use Throwable;

/**
 * The tracker refused or failed a request, or could not be reached. The
 * message names the operation and the HTTP status, never the request or
 * response body, which may carry report text or credentials.
 */
final class TrackerRequestFailedException extends TrackerException
{
    protected int $status = 502;

    public function __construct(string $message, public readonly ?int $httpStatus = null, ?Throwable $previous = null)
    {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    public static function forStatus(string $driver, string $operation, int $status): self
    {
        return new self("The [{$driver}] issue tracker failed to {$operation}: HTTP {$status}.", $status);
    }

    public static function unreachable(string $driver, string $operation, Throwable $previous): self
    {
        return new self("The [{$driver}] issue tracker could not be reached to {$operation}.", null, $previous);
    }

    public static function unexpected(string $driver, string $operation): self
    {
        return new self("The [{$driver}] issue tracker gave an answer Heckler cannot read to {$operation}.");
    }
}
