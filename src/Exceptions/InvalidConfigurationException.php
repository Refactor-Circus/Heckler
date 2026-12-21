<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Exceptions;

/**
 * A config value Heckler cannot work with, thrown at boot so a typo fails
 * the deploy instead of filing reports the wrong way.
 */
final class InvalidConfigurationException extends HecklerException
{
    protected int $status = 500;

    /**
     * @param  list<string>  $allowed
     */
    public static function notOneOf(string $key, mixed $value, array $allowed): self
    {
        return new self(sprintf(
            'The [%s] config value %s is not one of: %s.',
            $key,
            is_scalar($value) || $value === null ? (string) json_encode($value) : get_debug_type($value),
            implode(', ', $allowed),
        ));
    }
}
