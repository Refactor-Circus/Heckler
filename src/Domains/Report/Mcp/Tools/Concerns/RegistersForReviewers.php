<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Mcp\Tools\Concerns;

use Illuminate\Support\Facades\Auth;
use RefactorCircus\Heckler\Support\Authorization\HecklerAbilities;
use RefactorCircus\Keystone\Auth\Authorizer;

/**
 * An admin tool (approve, retry, dismiss) is offered only to holders of
 * `heckler.reports.manage` or `view-any` (criterion 36); while
 * authorization is off, to everyone. Its request still checks the policy.
 */
trait RegistersForReviewers
{
    public function shouldRegister(): bool
    {
        $authorizer = Authorizer::for($this->package());
        $user = Auth::user();

        return $authorizer->allows($user, HecklerAbilities::name('manage'))
            || $authorizer->allows($user, HecklerAbilities::name('view_any'));
    }
}
