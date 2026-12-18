<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Attachment\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Support\Policies\Policy;

/**
 * Who may download an attachment (criterion 31). An infected file is never
 * served to anyone. Holders of `view_any` read every other file; the
 * report's sender reads their own file once its scan came back clean, so a
 * pending, unscanned or errored file is for `view_any` holders only. Files
 * are stored through the report they belong to, so there is no `create`.
 */
class AttachmentPolicy extends Policy
{
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'view_any');
    }

    public function view(Model $user, AttachmentModel $attachment): bool
    {
        if ($attachment->scan_status === ScanStatus::Infected) {
            return false;
        }

        if ($this->holds($user, 'view_any')) {
            return true;
        }

        return $attachment->scan_status === ScanStatus::Clean
            && $user instanceof Authenticatable
            && $attachment->report?->isOwnedBy($user) === true;
    }
}
