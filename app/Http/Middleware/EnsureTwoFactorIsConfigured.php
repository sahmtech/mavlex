<?php

namespace App\Http\Middleware;

use App\Utils\TwoFactorUtil;
use Closure;

class EnsureTwoFactorIsConfigured
{
    public function __construct(protected TwoFactorUtil $twoFactor)
    {
    }

    public function handle($request, Closure $next)
    {
        $user = $request->user();
        if (! $user || ! $this->twoFactor->mustSetup($user)) {
            return $next($request);
        }

        if ($request->is('user/two-factor', 'user/two-factor/*', 'logout')) {
            return $next($request);
        }

        return redirect()
            ->route('two-factor.setup')
            ->with('status', [
                'success' => 0,
                'msg' => __('two_factor.setup_required'),
            ]);
    }
}
