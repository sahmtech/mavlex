<?php

namespace Modules\Accounting\Http\Controllers\Concerns;

use App\Utils\ModuleUtil;

/**
 * Single permission check for the accounting module.
 *
 * Access requires BOTH:
 *  - the business subscription includes the accounting module, and
 *  - the user is superadmin / business admin, or holds one of the given permissions.
 *
 * (The old checks OR-ed the subscription with the permission, so any user of a
 * subscribed business passed every check.)
 */
trait AuthorizesAccounting
{
    protected function accountingAllowed($permissions = []): bool
    {
        $user = auth()->user();
        if (empty($user)) {
            return false;
        }

        if ($user->can('superadmin')) {
            return true;
        }

        $business_id = request()->session()->get('user.business_id');

        if (! app(ModuleUtil::class)->hasThePermissionInSubscription($business_id, 'accounting_module')) {
            return false;
        }

        if ($user->can('Admin#'.$business_id)) {
            return true;
        }

        foreach ((array) $permissions as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    protected function authorizeAccounting($permissions = []): void
    {
        if (! $this->accountingAllowed($permissions)) {
            abort(403, 'Unauthorized action.');
        }
    }

    protected function accountingBusinessId()
    {
        return request()->session()->get('user.business_id');
    }
}
