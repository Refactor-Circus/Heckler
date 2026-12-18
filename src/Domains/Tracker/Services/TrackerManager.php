<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Services;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use RefactorCircus\Heckler\Domains\Tracker\Contracts\Tracker;
use RefactorCircus\Heckler\Domains\Tracker\Drivers\Jira\JiraTracker;
use RefactorCircus\Heckler\Domains\Tracker\Exceptions\TrackerNotConfiguredException;

/**
 * Resolves the tracker `heckler.tracker.driver` names: `jira`, `null`, or a
 * driver a host registered with Heckler::extendTracker().
 *
 * The driver is built on every call and never cached, so a changed config
 * applies at once and nothing outlives a request (Octane). What the manager
 * keeps is code-level: the registered creators and, in tests, the fake.
 */
final class TrackerManager
{
    /**
     * @var array<string, Closure(Container): Tracker>
     */
    private array $creators = [];

    private ?Tracker $fake = null;

    public function __construct(
        private readonly Container $container,
        private readonly Repository $config,
    ) {}

    /**
     * The tracker of that name, or of `heckler.tracker.driver`. A fake set
     * with swap() wins over every name.
     *
     * @throws TrackerNotConfiguredException for a name with no driver
     */
    public function driver(?string $name = null): Tracker
    {
        if ($this->fake !== null) {
            return $this->fake;
        }

        $name ??= $this->defaultDriver();

        if (isset($this->creators[$name])) {
            return ($this->creators[$name])($this->container);
        }

        return match ($name) {
            JiraTracker::NAME => $this->container->make(JiraTracker::class),
            NullTracker::NAME => new NullTracker,
            default => throw TrackerNotConfiguredException::unknownDriver($name, $this->names()),
        };
    }

    public function defaultDriver(): string
    {
        $driver = $this->config->get('heckler.tracker.driver', NullTracker::NAME);

        return is_string($driver) && $driver !== '' ? $driver : NullTracker::NAME;
    }

    /**
     * Register a driver. The closure is given the container and called on
     * every resolve; a name of a built-in driver replaces it.
     *
     * @param  Closure(Container): Tracker  $creator
     */
    public function extend(string $name, Closure $creator): static
    {
        $this->creators[$name] = $creator;

        return $this;
    }

    /**
     * Every driver name that resolves.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_values(array_unique([JiraTracker::NAME, NullTracker::NAME, ...array_keys($this->creators)]));
    }

    /**
     * Answer every resolve with this tracker (a test's fake), or stop doing
     * so with null.
     */
    public function swap(?Tracker $tracker): static
    {
        $this->fake = $tracker;

        return $this;
    }
}
