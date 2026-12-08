<?php

namespace App\Utils;

use App\User;

class LoginEligibility
{
    public function __construct(protected ModuleUtil $moduleUtil)
    {
    }

    public function rejectionMessage(User $user): ?string
    {
        if (empty($user->business) || ! $user->business->is_active) {
            return __('lang_v1.business_inactive');
        }

        if ($user->status != 'active') {
            return __('lang_v1.user_inactive');
        }

        if (! $user->allow_login) {
            return __('lang_v1.login_not_allowed');
        }

        if (app(LoginSecurityUtil::class)->mustVerifyEmail($user)) {
            return __('login_security.email_not_verified');
        }

        if (($user->user_type == 'user_customer') && ! $this->moduleUtil->hasThePermissionInSubscription($user->business_id, 'crm_module')) {
            return __('lang_v1.business_dont_have_crm_subscription');
        }

        return null;
    }
}
