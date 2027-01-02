<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Heckler\Heckler;
use RefactorCircus\Keystone\Features\Features;

/**
 * Whether a user may send feedback right now (criteria 26, 36): Heckler's
 * `feedback` and `submit` switches (the `feedback` feature and the host's
 * gate) and the `submissions` feature. Filing is not asked: with filing off,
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
            && app(Features::class)->activeFor('heckler.submissions', $user);
    }
}
