<?php

namespace Modules\Connector\Http\Controllers\Api;

use App\BusinessLocation;
use App\CashierErrorReport;
use App\Utils\CashierDeviceUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * @group Cashier errors
 * @authenticated
 */
class CashierErrorController extends ApiController
{
    /**
     * Errors collected by the cashier app, sent when it is online.
     *
     * @bodyParam installation_id string required
     * @bodyParam errors.*.type string crash, upload, print or backup
     * @bodyParam errors.*.fingerprint string required
     * @bodyParam errors.*.message string required
     * @bodyParam errors.*.stack string
     * @bodyParam errors.*.count int
     * @bodyParam errors.*.first_at int unix time
     * @bodyParam errors.*.last_at int unix time
     */
    public function store(Request $request, CashierDeviceUtil $deviceUtil)
    {
        $user = Auth::user();
        $text = function ($value, $length) {
            return is_scalar($value) ? mb_substr(mb_scrub(trim((string) $value)), 0, $length) : '';
        };

        $installation = $text($request->input('installation_id'), 64);
        $errors = $request->input('errors');
        if ($installation === '' || ! is_array($errors)) {
            return response()->json(['success' => 0], 422);
        }

        $device = $deviceUtil->fromHeader($request->header('X-Cashier-Device'), $user->business_id);
        $location_id = BusinessLocation::where('business_id', $user->business_id)
            ->where('id', (int) $request->input('location_id'))->value('id');
        $common = [
            'location_id' => $location_id ?? optional($device)->location_id,
            'cashier_device_id' => optional($device)->id,
            'user_id' => $user->id,
            'device_name' => $text($request->input('device_name'), 191),
            'platform' => $text($request->input('platform'), 50),
            'os_version' => $text($request->input('os_version'), 191),
            'app_version' => $text($request->input('app_version'), 50),
        ];

        $now = \Carbon::now('UTC');
        $oldest = $now->copy()->subDays(CashierErrorReport::KEEP_DAYS - 1);
        // The clock of the device may be wrong.
        $time = function ($value) use ($now, $oldest) {
            $at = (int) $value > 0 ? \Carbon::createFromTimestampUTC((int) $value) : $now;

            return ($at->gt($now) ? $now : $at->max($oldest))->toDateTimeString();
        };

        foreach (array_slice($errors, 0, 50) as $error) {
            if (! is_array($error)) {
                continue;
            }
            $message = $text($error['message'] ?? '', 1000);
            $fingerprint = $text($error['fingerprint'] ?? '', 64);
            if ($message === '' || $fingerprint === '') {
                continue;
            }
            $type = $text($error['type'] ?? '', 20);
            $count = min(100000, max(1, (int) ($error['count'] ?? 1)));
            $last_at = $time($error['last_at'] ?? 0);
            $first_at = min($time($error['first_at'] ?? 0), $last_at);
            $latest = $common + [
                'message' => $message,
                'stack' => $text($error['stack'] ?? '', 6000),
                'received_at' => $now->toDateTimeString(),
            ];

            DB::transaction(function () use ($user, $installation, $fingerprint, $type, $count, $first_at, $last_at, $latest) {
                $key = ['business_id' => $user->business_id, 'installation_id' => $installation, 'fingerprint' => $fingerprint];
                $report = CashierErrorReport::where($key)->lockForUpdate()->first();
                if (empty($report)) {
                    CashierErrorReport::create($key + $latest + [
                        'type' => in_array($type, CashierErrorReport::TYPES) ? $type : 'crash',
                        'occurrences' => $count,
                        'first_at' => $first_at,
                        'last_at' => $last_at,
                    ]);

                    return;
                }
                $report->fill($latest);
                $report->occurrences = min(4000000000, $report->occurrences + $count);
                $report->last_at = max($report->last_at, $last_at);
                // It came back after being marked as solved.
                if ($report->resolved_at && $last_at > $report->resolved_at) {
                    $report->resolved_at = null;
                    $report->resolved_by = null;
                }
                $report->save();
            });
        }

        if (random_int(1, 50) === 1) {
            CashierErrorReport::prune();
        }

        return $this->respond(['success' => 1]);
    }
}
