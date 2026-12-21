<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Support;

use Illuminate\Contracts\Config\Repository;
use RefactorCircus\Heckler\Exceptions\PseudonymKeyMissingException;

/**
 * The reporter's pseudonym in the tracker (criterion 72, decision Q-10): a
 * stable HMAC-SHA256 of the user morph, keyed by the dedicated
 * `heckler.pseudonym_key`, never `app.key`. Rotating the app key keeps
 * pseudonyms stable, so support can correlate one reporter's reports
 * without knowing who sent them.
 */
final readonly class Pseudonym
{
    public function __construct(
        private Repository $config,
    ) {}

    /**
     * @throws PseudonymKeyMissingException when no `heckler.pseudonym_key` is set
     */
    public function for(string $userType, string $userId): string
    {
        $key = $this->config->get('heckler.pseudonym_key');

        if (! is_string($key) || trim($key) === '') {
            throw new PseudonymKeyMissingException;
        }

        return hash_hmac('sha256', $userType.':'.$userId, $key);
    }
}
