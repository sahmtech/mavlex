<?php

namespace App\Http\Middleware;

use App\Utils\CashierDeviceUtil;
use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * Cashier versions that know about devices send X-Cashier-Device. A stopped or
 * unlinked device cannot download the catalogue, but may still upload what it
 * sold. Requests without the header (older versions, other apps) pass as before.
 */
class CheckCashierDevice
{
    const DOWNLOADS = [
        'connector/api/product', 'connector/api/product/*',
        'connector/api/variation', 'connector/api/variation/*',
        'connector/api/taxonomy', 'connector/api/taxonomy/*',
    ];

    public function handle($request, Closure $next)
    {
        $header = $request->header('X-Cashier-Device');
        if (empty($header) || ! Auth::check()) {
            return $next($request);
        }

        $util = app(CashierDeviceUtil::class);
        $device = $util->fromHeader($header, Auth::user()->business_id);
        if ($request->isMethod('get') && $request->is(self::DOWNLOADS) && (empty($device) || ! $device->canWork())) {
            $msg = __('cashier_devices.'.(empty($device) ? 'api_unlinked' : 'api_stopped'));

            return response()->json(['message' => $msg, 'error' => ['message' => $msg]], 403);
        }

        if (! empty($device) && (empty($device->last_seen_at) || $device->last_seen_at->diffInMinutes() >= 5)) {
            $util->seen($device);
        }

        return $next($request);
    }
}
