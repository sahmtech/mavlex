<?php

namespace App\Http\Middleware;

use Closure;

class CheckUserLogin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $user = $request->user();
        $blockedType = $user->user_type != 'user';
        $blockedLogin = $user->allow_login != 1;
        $isHome = request()->segment(1) == 'home';
        $isTwoFactorSetup = $request->is('user/two-factor', 'user/two-factor/*');

        if (($blockedType || $blockedLogin) && ! $isHome && ! ($blockedType && $isTwoFactorSetup)) {
            abort(403, 'Unauthorized action.');
        }

        return $next($request);
    }
}
