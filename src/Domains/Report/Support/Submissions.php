<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Heckler\Heckler;

/**
 * Whether a user may send feedback right now (criteria 26, 36): Heckler's
 * `feedback` and `submit` switches (`heckler.enabled` and the host's gate)
 * and `heckler.submissions.enabled`. Filing is not asked: with filing off,
 * reports wait in the inbox. The submit action does not ask this; the
 * request and the tool's registration do.
 */
final class Submissions
{
    public static function open(?Authenticatable $user): bool
    {
        $heckler = app(Heckler::class);

        return $heckler->allows(Heckler::FEEDBACK, $user)
            && $heckler->allows(Heckler::SUBMIT, $user)
            && (bool) config('heckler.submissions.enabled', true);
    }
}
