<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

trait ScopesBranches
{
    /**
     * Branch ids for the current request: the requested branch (if the user may see it)
     * or every branch in the user's scope. Null means all branches.
     *
     * @return list<int>|null
     */
    protected function scopedBranchIds(Request $request): ?array
    {
        $user = $request->user();

        if ($request->filled('branch_id')) {
            $id = (int) $request->input('branch_id');
            abort_unless($user->canAccessBranch($id), 403, 'You do not have access to this branch.');

            return [$id];
        }

        return $user->accessibleBranchIds();
    }
}
