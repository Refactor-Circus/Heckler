<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Support\Authorization\HecklerAbilities;
use RefactorCircus\Keystone\Policies\Policy;

/**
 * Who may download an attachment. An infected file is never served to
 * anyone. Holders of `view_any` read every other file; a pending or
 * unscanned one only they may read. Files are stored through the report
 * they belong to, so there is no `create` here.
 */
class AttachmentPolicy extends Policy
{
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'view_any');
    }

    public function view(Model $user, AttachmentModel $attachment): bool
    {
        return $attachment->scan_status !== ScanStatus::Infected && $this->holds($user, 'view_any');
    }

    /**
     * Whether the user holds the ability configured under
     * `heckler.abilities.{key}`. A user model that is not `Authenticatable`
     * holds none.
     */
    protected function holds(Model $user, string $key): bool
    {
        return $user instanceof Authenticatable && $this->allowsAbility($user, HecklerAbilities::name($key));
    }
}
