<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Exceptions;

/**
 * The tracker's config is missing or wrong: a credential, the project, the
 * driver's name. The message names the config key and its env var.
 */
final class TrackerNotConfiguredException extends TrackerException
{
    protected int $status = 500;

    public function __construct(string $message, public readonly ?string $key = null, public readonly ?string $env = null)
    {
        parent::__construct($message);
    }

    /**
     * A config value the driver needs and does not have.
     */
    public static function missing(string $driver, string $key, string $env): self
    {
        return new self("The [{$driver}] issue tracker needs [{$key}]: set {$env}.", $key, $env);
    }

    /**
     * A config value that is set but not one the driver accepts.
     *
     * @param  list<string>  $allowed
     */
    public static function invalid(string $driver, string $key, string $env, mixed $value, array $allowed): self
    {
        $shown = is_scalar($value) || $value === null ? (string) json_encode($value) : get_debug_type($value);

        return new self("The [{$driver}] issue tracker cannot use [{$key}] {$shown} ({$env}): use one of ".implode(', ', $allowed).'.', $key, $env);
    }

    /**
     * `heckler.tracker.driver` names no driver Heckler has.
     *
     * @param  list<string>  $available
     */
    public static function unknownDriver(string $name, array $available): self
    {
        return new self("There is no [{$name}] issue tracker driver (heckler.tracker.driver, HECKLER_TRACKER); use one of: ".implode(', ', $available).', or register it with Heckler::extendTracker().', 'heckler.tracker.driver', 'HECKLER_TRACKER');
    }

    /**
     * The null tracker was asked to write.
     */
    public static function noTracker(string $operation): self
    {
        return new self("No issue tracker is configured, so Heckler cannot {$operation} (heckler.tracker.driver, HECKLER_TRACKER).", 'heckler.tracker.driver', 'HECKLER_TRACKER');
    }
}
