<?php

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use App\Support\Permissions;

class ReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permissions::REPORTS_VIEW);
    }

    public function view(User $user, Report $report): bool
    {
        return $user->hasPermission(Permissions::REPORTS_VIEW) && $user->canAccessBranch($report->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permissions::REPORTS_CREATE);
    }

    public function update(User $user, Report $report): bool
    {
        return $report->status->isEditable()
            && $user->hasPermission(Permissions::REPORTS_CREATE)
            && $this->ownsOrManages($user, $report);
    }

    public function submit(User $user, Report $report): bool
    {
        return $user->hasPermission(Permissions::REPORTS_SUBMIT) && $this->ownsOrManages($user, $report);
    }

    public function delete(User $user, Report $report): bool
    {
        return $report->status === ReportStatus::Draft
            && $user->hasPermission(Permissions::REPORTS_DELETE)
            && $this->ownsOrManages($user, $report);
    }

    /** Approvers review reports in their scope, but never their own (segregation of duties). */
    public function review(User $user, Report $report): bool
    {
        return $user->hasPermission(Permissions::REPORTS_REVIEW)
            && $user->canAccessBranch($report->branch_id)
            && ($report->created_by !== $user->id || $user->isSuperAdmin());
    }

    public function reopen(User $user, Report $report): bool
    {
        return $user->hasPermission(Permissions::REPORTS_REOPEN) && $user->canAccessBranch($report->branch_id);
    }

    private function ownsOrManages(User $user, Report $report): bool
    {
        if (! $user->canAccessBranch($report->branch_id)) {
            return false;
        }

        return $report->created_by === $user->id || $user->hasPermission(Permissions::REPORTS_UPDATE_ANY);
    }
}
