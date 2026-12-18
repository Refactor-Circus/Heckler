<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Triage\Contracts;

use RefactorCircus\Heckler\Domains\Triage\Data\TriageDecision;

/**
 * Runs triage for one report's redacted text. Bound to `AgentTriager`;
 * `Heckler::fakeTriage()` swaps in a scripted fake.
 */
interface Triager
{
    /**
     * @param  string  $redactedMessage  The message after redaction (criterion 70).
     * @param  string  $type  The type key the reporter chose.
     * @param  string|null  $pagePath  The page's path, without query or fragment.
     */
    public function triage(string $redactedMessage, string $type, ?string $pagePath): TriageDecision;
}
