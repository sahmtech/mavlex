<?php

namespace Modules\Accounting\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingPeriodLock;
use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;
use Modules\Accounting\Services\LedgerService;

/**
 * Closing accounting periods (months). A closed month accepts no new, changed or deleted entry
 * line; corrections go to an open period as new (reversing) entries.
 */
class PeriodLockController extends Controller
{
    use AuthorizesAccounting;

    public function index(Request $request)
    {
        $this->authorizeAccounting(['accounting.period_locks']);
        $business_id = $this->accountingBusinessId();

        $year = (int) ($request->input('year') ?: date('Y'));
        if ($year < 2000 || $year > 2100) {
            $year = (int) date('Y');
        }

        $locks = AccountingPeriodLock::where('accounting_period_locks.business_id', $business_id)
            ->where('accounting_period_locks.lock_year', $year)
            ->leftJoin('users as u', 'u.id', '=', 'accounting_period_locks.created_by')
            ->get(['accounting_period_locks.*', DB::raw("CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) as locked_by")])
            ->keyBy('lock_month');

        $counts = DB::table('accounting_acc_trans_mappings')
            ->where('business_id', $business_id)
            ->whereYear('operation_date', $year)
            ->select(DB::raw('MONTH(operation_date) as m'), DB::raw('COUNT(*) as c'))
            ->groupBy('m')
            ->pluck('c', 'm');

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = [
                'name' => Carbon::create($year, $m, 1)->locale(app()->getLocale())->translatedFormat('F'),
                'lock' => $locks->get($m),
                'entries' => (int) ($counts[$m] ?? 0),
            ];
        }

        $years = AccountingPeriodLock::where('business_id', $business_id)->distinct()->pluck('lock_year')
            ->push((int) date('Y'))->push($year)->unique()->sort()->values();

        return view('accounting::period_lock.index', compact('months', 'year', 'years'));
    }

    /**
     * Closes one month, or every month of the year up to it (up_to = 1).
     */
    public function store(Request $request)
    {
        $this->authorizeAccounting(['accounting.period_locks']);
        $business_id = $this->accountingBusinessId();

        $request->validate([
            'lock_year' => 'required|integer|min:2000|max:2100',
            'lock_month' => 'required|integer|min:1|max:12',
        ]);
        $year = (int) $request->lock_year;
        $last = (int) $request->lock_month;
        $first = $request->input('up_to') ? 1 : $last;

        $closed = [];
        for ($m = $first; $m <= $last; $m++) {
            $lock = AccountingPeriodLock::firstOrCreate(
                ['business_id' => $business_id, 'lock_year' => $year, 'lock_month' => $m],
                ['created_by' => auth()->id()]
            );
            if ($lock->wasRecentlyCreated) {
                $closed[] = sprintf('%04d-%02d', $year, $m);
            }
        }
        LedgerService::forgetLocks($business_id);

        if (! empty($closed)) {
            LedgerService::audit($business_id, 'period_closed', 'period', null, implode(', ', $closed),
                __('accounting::lang.audit_period_closed_desc', ['periods' => implode(', ', $closed)]));
        }

        return redirect()
            ->action([self::class, 'index'], ['year' => $year])
            ->with('status', ['success' => 1, 'msg' => empty($closed) ? __('accounting::lang.period_already_closed') : __('accounting::lang.period_closed_success', ['periods' => implode(', ', $closed)])]);
    }

    /**
     * Re-opens a month. The reason is kept in the audit log.
     */
    public function destroy(Request $request, $id)
    {
        $this->authorizeAccounting(['accounting.period_locks']);
        $business_id = $this->accountingBusinessId();

        $lock = AccountingPeriodLock::where('business_id', $business_id)->where('id', $id)->firstOrFail();
        $reason = trim((string) $request->input('reason'));
        if ($reason === '') {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => __('accounting::lang.period_reopen_reason_required')]);
        }

        $period = sprintf('%04d-%02d', $lock->lock_year, $lock->lock_month);
        $lock->delete();
        LedgerService::forgetLocks($business_id);
        LedgerService::audit($business_id, 'period_reopened', 'period', $id, $period,
            __('accounting::lang.audit_period_reopened_desc', ['period' => $period]).' - '.$reason,
            ['period' => $period, 'locked_by' => $lock->created_by, 'locked_at' => (string) $lock->created_at], ['reason' => $reason]);

        return redirect()
            ->action([self::class, 'index'], ['year' => $lock->lock_year])
            ->with('status', ['success' => 1, 'msg' => __('accounting::lang.period_reopened_success', ['period' => $period])]);
    }
}
