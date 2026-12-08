<?php

namespace App\Utils;

use App\UserSession;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SessionTracker
{
    public function activeSince(?Carbon $now = null, ?int $minutes = null): Carbon
    {
        $minutes = max(1, $minutes ?? (int) config('session.lifetime', 120));

        return ($now ?: now())->copy()->subMinutes($minutes);
    }

    public static function deviceParts(?string $agent): array
    {
        $agent = (string) $agent;
        $mobile = preg_match('/Mobile|Android|iPhone|iPad|iPod/i', $agent) === 1;
        $browser = 'Browser';

        foreach ([
            'Edg' => 'Edge',
            'OPR' => 'Opera',
            'Chrome' => 'Chrome',
            'Firefox' => 'Firefox',
            'Safari' => 'Safari',
        ] as $needle => $name) {
            if ($agent !== '' && stripos($agent, $needle) !== false) {
                $browser = $name;
                break;
            }
        }

        return ['mobile' => $mobile, 'browser' => $browser];
    }

    public static function deviceLabel(?string $agent): string
    {
        $parts = self::deviceParts($agent);
        $kind = $parts['mobile'] ? __('session_mgmt.mobile') : __('session_mgmt.desktop');

        return $kind.' • '.$parts['browser'];
    }

    public static function pageLabel(?string $route, ?string $path): string
    {
        if ($route) {
            $key = 'session_mgmt.routes.'.str_replace(['.', '-'], '_', $route);
            $label = __($key);
            if ($label !== $key) {
                return $label;
            }
        }

        $path = '/'.ltrim((string) $path, '/');

        return $path === '/' ? '—' : $path;
    }

    public function wasEnded(string $sessionId): bool
    {
        return UserSession::where('session_id', $sessionId)
            ->whereNotNull('logged_out_at')
            ->exists();
    }

    public function touch(Request $request): void
    {
        $user = $request->user();
        if (! $user || ! $request->hasSession()) {
            return;
        }

        $sessionId = (string) $request->session()->getId();
        if ($sessionId === '') {
            return;
        }

        $route = optional($request->route())->getName();
        $route = $route ? substr($route, 0, 120) : null;
        $path = substr('/'.ltrim($request->path(), '/'), 0, 190);
        $row = UserSession::where('session_id', $sessionId)->first();
        if ($row && $row->logged_out_at) {
            return;
        }

        $now = now();
        if ($row
            && (int) $row->user_id === (int) $user->id
            && $row->last_route === $route
            && $row->last_path === $path
            && $row->last_activity_at
            && $row->last_activity_at->gt($now->copy()->subSeconds(30))) {
            return;
        }

        UserSession::updateOrCreate(
            ['session_id' => $sessionId],
            [
                'user_id' => $user->id,
                'ip_address' => substr((string) $request->ip(), 0, 45),
                'user_agent' => substr((string) $request->userAgent(), 0, 512),
                'device' => self::deviceLabel($request->userAgent()),
                'last_route' => $route,
                'last_path' => $path,
                'last_activity_at' => $now,
                'logged_out_at' => null,
            ]
        );
    }

    public function markEnded(string $sessionId): void
    {
        UserSession::where('session_id', $sessionId)
            ->whereNull('logged_out_at')
            ->update(['logged_out_at' => now()]);
    }

    public function destroyStore(string $sessionId): void
    {
        session()->getHandler()->destroy($sessionId);
    }

    public function end(string $sessionId): void
    {
        $this->markEnded($sessionId);
        $this->destroyStore($sessionId);
    }

    public function endUser(int $userId, ?string $exceptSessionId = null): void
    {
        $ids = UserSession::where('user_id', $userId)
            ->whereNull('logged_out_at')
            ->when($exceptSessionId, function ($query) use ($exceptSessionId) {
                $query->where('session_id', '!=', $exceptSessionId);
            })
            ->pluck('session_id');

        foreach ($ids as $sessionId) {
            $this->end($sessionId);
        }
    }
}
