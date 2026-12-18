<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Tracker\Contracts;

/**
 * A tracker that sets a priority on the issues it creates, mapped from
 * Heckler's (`low`, `normal`, `high`, `urgent`) through its config.
 */
interface MapsPriority
{
    /**
     * The tracker's priority for Heckler's, or null when it maps to none.
     */
    public function mapPriority(string $priority): ?string;
}
