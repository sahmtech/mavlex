<?php

namespace Modules\Connector\Http\Controllers\Api;

use App\CashRegister;
use App\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * @group Cashier backups
 * @authenticated
 */
class CashierBackupController extends ApiController
{
    /**
     * Key of this client. A backup can be opened by any cashier of the client
     * after logging in, and by nobody else.
     */
    public function key()
    {
        $business_id = Auth::user()->business_id;
        DB::table('cashier_backup_keys')->insertOrIgnore([
            'business_id' => $business_id,
            'secret' => bin2hex(random_bytes(32)),
            'created_at' => \Carbon::now('UTC')->toDateTimeString(),
        ]);

        return $this->respond([
            'success' => 1,
            'business_id' => $business_id,
            'key' => DB::table('cashier_backup_keys')->where('business_id', $business_id)->value('secret'),
        ]);
    }

    /**
     * Which documents of a backup did the server already receive?
     *
     * @bodyParam sells array invoice numbers
     * @bodyParam returns array ids of the original sales on the server
     * @bodyParam shifts.*.key string
     * @bodyParam shifts.*.created_at string
     * @bodyParam shifts.*.location_id int
     * @bodyParam shifts.*.user_id int
     */
    public function check(Request $request)
    {
        $business_id = Auth::user()->business_id;
        $rows = function ($key) use ($request) {
            $value = $request->input($key);

            return is_array($value) ? array_slice($value, 0, 500) : [];
        };

        $numbers = array_unique(array_filter($rows('sells'), 'is_string'));
        $sells = empty($numbers) ? [] : Transaction::where('business_id', $business_id)
            ->where('type', 'sell')
            ->whereIn('invoice_no', $numbers)
            ->with(['sell_lines' => function ($query) {
                $query->whereNull('parent_sell_line_id')->orderBy('id');
            }])
            ->get(['id', 'location_id', 'invoice_no', 'transaction_date', 'final_total'])
            ->map(function ($sell) {
                return [
                    'id' => $sell->id,
                    'location_id' => $sell->location_id,
                    'invoice_no' => $sell->invoice_no,
                    'date' => substr((string) $sell->getRawOriginal('transaction_date'), 0, 16),
                    'total' => (float) $sell->final_total,
                    'lines' => $sell->sell_lines->map(function ($line) {
                        return ['id' => $line->id, 'variation_id' => $line->variation_id];
                    })->values()->all(),
                ];
            })->values()->all();

        $parents = array_unique(array_map('intval', array_filter($rows('returns'), 'is_numeric')));
        $returns = empty($parents) ? [] : Transaction::where('business_id', $business_id)
            ->where('type', 'sell_return')
            ->whereIn('return_parent_id', $parents)
            ->get(['id', 'return_parent_id', 'final_total'])
            ->map(function ($return) {
                return ['id' => $return->id, 'parent_id' => $return->return_parent_id, 'total' => (float) $return->final_total];
            })->values()->all();

        $shifts = [];
        foreach ($rows('shifts') as $shift) {
            $at = is_array($shift) ? substr((string) ($shift['created_at'] ?? ''), 0, 16) : '';
            if (! preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d$/', $at)) {
                continue;
            }
            $register = CashRegister::where('business_id', $business_id)
                ->where('location_id', (int) ($shift['location_id'] ?? 0))
                ->where('user_id', (int) ($shift['user_id'] ?? 0))
                ->whereBetween('created_at', [$at.':00', $at.':59'])
                ->orderByDesc('id')->first(['id', 'status']);
            if ($register) {
                $shifts[] = ['key' => $shift['key'] ?? null, 'id' => $register->id, 'status' => $register->status];
            }
        }

        return $this->respond(['success' => 1, 'sells' => $sells, 'returns' => $returns, 'shifts' => $shifts]);
    }
}
