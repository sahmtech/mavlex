<?php

namespace App\Http\Middleware;

use App\Utils\MaintenanceModeUtil;
use Closure;
use Illuminate\Http\Request;

class CheckMaintenanceMode
{
    public function __construct(protected MaintenanceModeUtil $maintenance)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        try {
            if (! $this->maintenance->isEnabled()) {
                return $next($request);
            }
        } catch (\Throwable $e) {
            return $next($request);
        }

        if ($this->maintenance->hasEnded()) {
            $this->maintenance->disable();

            return $next($request);
        }

        if ($this->isExempt($request) || $this->isSuperadmin()) {
            return $next($request);
        }

        $endsAt = $this->maintenance->endsAt();
        $response = response()->view('maintenance', [
            'endsAt' => $endsAt,
            'showCountdown' => $endsAt !== null,
        ], 503);

        if ($endsAt !== null) {
            $response->header('Retry-After', (string) max(1, $endsAt->diffInSeconds(now())));
        }

        return $response;
    }

    protected function isExempt(Request $request): bool
    {
        return $request->is(
            'login',
            'logout',
            'password/*',
            'two-factor-challenge',
            'two-factor-challenge/*',
            'install',
            'install/*'
        );
    }

    protected function isSuperadmin(): bool
    {
        $user = auth()->user();

        return $user && $user->can('superadmin');
    }
}
