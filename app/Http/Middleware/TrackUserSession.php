<?php

namespace App\Http\Middleware;

use App\Utils\SessionTracker;
use Closure;
use Illuminate\Support\Facades\Auth;

class TrackUserSession
{
    public function __construct(protected SessionTracker $tracker)
    {
    }

    public function handle($request, Closure $next)
    {
        if (! $request->hasSession() || ! $request->user()) {
            return $next($request);
        }

        try {
            $sessionId = (string) $request->session()->getId();
            if ($sessionId !== '' && $this->tracker->wasEnded($sessionId)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login');
            }

            $this->tracker->touch($request);
        } catch (\Throwable $e) {
            \Log::warning('Session tracking skipped: '.$e->getMessage());
        }

        return $next($request);
    }
}
