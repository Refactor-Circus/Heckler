<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Domains\Report\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Heckler\Domains\Report\Models\ReportModel;
use RefactorCircus\Heckler\Support\Policies\Policy;

/**
 * Who may do what with a report (criterion 83). Its sender may read it and
 * is the only one who may change their consent; `view-any` reads every
 * report; `manage` approves, retries and dismisses. With
 * `heckler.authorization.enabled` off every signed-in user passes, and
 * consent stays the sender's alone.
 */
class ReportPolicy extends Policy
{
    /**
     * Listing every report; a user's own list needs no ability.
     */
    public function viewAny(Model $user): bool
    {
        return $this->holds($user, 'view_any');
    }

    public function view(Model $user, ReportModel $report): bool
    {
        return $this->owns($user, $report) || $this->holds($user, 'view_any');
    }

    public function create(Model $user): bool
    {
        return $this->holds($user, 'submit');
    }

    public function updateConsent(Model $user, ReportModel $report): bool
    {
        return $this->owns($user, $report);
    }

    public function approve(Model $user, ReportModel $report): bool
    {
        return $this->holds($user, 'manage');
    }

    public function retry(Model $user, ReportModel $report): bool
    {
        return $this->holds($user, 'manage');
    }

    public function dismiss(Model $user, ReportModel $report): bool
    {
        return $this->holds($user, 'manage');
    }

    protected function owns(Model $user, ReportModel $report): bool
    {
        return $user instanceof Authenticatable && $report->isOwnedBy($user);
    }
}
