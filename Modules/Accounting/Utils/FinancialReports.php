<?php

namespace Modules\Accounting\Utils;

use App\Utils\BusinessUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Yajra\DataTables\Facades\DataTables;

/**
 * Balances used by the financial reports.
 *
 * Every report reads the journal lines (accounting_accounts_transactions) of the business:
 *  - the balance of an account at a date is the sum of all its lines up to that date;
 *  - opening balance lines (sub_type opening_balance) always belong to the opening column;
 *  - parent accounts get the totals of their children (lines are posted on leaf accounts only).
 */
class FinancialReports
{
    /** Accounts whose balance is normally on the debit side */
    const DEBIT_NATURE = ['asset', 'expense', 'expenses', 'cost_goods_sold'];

    /** Accounts of the income statement */
    const PROFIT_LOSS_TYPES = ['income', 'expense', 'expenses', 'cost_goods_sold'];

    const OPENING_SUB_TYPE = 'opening_balance';

    protected $businessUtil;

    public function __construct(BusinessUtil $businessUtil)
    {
        $this->businessUtil = $businessUtil;
    }

    /**
     * Report period [start, end] as Y-m-d, the current financial year by default.
     */
    public function period($business_id, $start_date = null, $end_date = null)
    {
        $start = $this->validDate($start_date);
        $end = $this->validDate($end_date);
        if (empty($start) || empty($end)) {
            $fy = $this->businessUtil->getCurrentFinancialYear($business_id);
            $start = $start ?: Carbon::parse($fy['start'])->format('Y-m-d');
            $end = $end ?: Carbon::parse($fy['end'])->format('Y-m-d');
        }
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        return ['start' => $start, 'end' => $end];
    }

    public function validDate($date)
    {
        if (empty($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $date)) {
            return null;
        }
        try {
            return Carbon::parse(substr($date, 0, 10))->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** First day of the financial year that contains $date */
    public function financialYearStart($business_id, $date)
    {
        $month = (int) DB::table('business')->where('id', $business_id)->value('fy_start_month') ?: 1;
        $date = Carbon::parse($date);
        $start = Carbon::create($date->year, $month, 1)->startOfDay();
        if ($start->gt($date)) {
            $start->subYear();
        }

        return $start->format('Y-m-d');
    }

    /**
     * The chart of accounts with depth (1 = main account) and children.
     */
    public function accounts($business_id)
    {
        $accounts = DB::table('accounting_accounts')
            ->where('business_id', $business_id)
            ->get(['id', 'parent_account_id', 'gl_code', 'name', 'account_primary_type', 'status'])
            ->keyBy('id');

        foreach ($accounts as $account) {
            $account->children = [];
        }
        foreach ($accounts as $account) {
            if (! empty($account->parent_account_id) && isset($accounts[$account->parent_account_id])) {
                $accounts[$account->parent_account_id]->children[] = $account->id;
            }
        }
        foreach ($accounts as $account) {
            $depth = 1;
            $parent = $account->parent_account_id;
            $seen = [];
            while (! empty($parent) && isset($accounts[$parent]) && ! isset($seen[$parent])) {
                $seen[$parent] = true;
                $depth++;
                $parent = $accounts[$parent]->parent_account_id;
            }
            $account->depth = $depth;
            $account->is_leaf = empty($account->children);
        }

        return $accounts;
    }

    /**
     * Opening (before $start, plus opening balance lines) and period totals of each account.
     * $start null = no opening part: everything up to $end is in the period.
     *
     * @return array [account id => ['od' => , 'oc' => , 'pd' => , 'pc' => ]]
     */
    public function movements($business_id, $start, $end, $cost_center_id = null)
    {
        $end_time = $end.' 23:59:59';
        $query = DB::table('accounting_accounts_transactions as t')
            ->join('accounting_accounts as a', 'a.id', '=', 't.accounting_account_id')
            ->where('a.business_id', $business_id)
            ->where('t.operation_date', '<=', $end_time)
            ->when(! empty($cost_center_id), function ($q) use ($cost_center_id) {
                $q->where('t.cost_center_id', $cost_center_id);
            })
            ->groupBy('t.accounting_account_id');

        if (empty($start)) {
            $query->selectRaw("t.accounting_account_id as id,
                0 as od, 0 as oc,
                SUM(IF(t.type = 'debit', t.amount, 0)) as pd,
                SUM(IF(t.type = 'credit', t.amount, 0)) as pc");
        } else {
            $opening = "(t.operation_date < ? OR t.sub_type = '".self::OPENING_SUB_TYPE."')";
            $start_time = $start.' 00:00:00';
            $query->selectRaw("t.accounting_account_id as id,
                SUM(IF($opening AND t.type = 'debit', t.amount, 0)) as od,
                SUM(IF($opening AND t.type = 'credit', t.amount, 0)) as oc,
                SUM(IF(NOT $opening AND t.type = 'debit', t.amount, 0)) as pd,
                SUM(IF(NOT $opening AND t.type = 'credit', t.amount, 0)) as pc",
                [$start_time, $start_time, $start_time, $start_time]);
        }

        $result = [];
        foreach ($query->get() as $row) {
            $result[$row->id] = [
                'od' => (float) $row->od, 'oc' => (float) $row->oc,
                'pd' => (float) $row->pd, 'pc' => (float) $row->pc,
            ];
        }

        return $result;
    }

    /**
     * Adds to each account the totals of its own lines and of all its children.
     */
    public function rollUp($accounts, array $movements)
    {
        foreach ($accounts as $account) {
            $own = $movements[$account->id] ?? ['od' => 0, 'oc' => 0, 'pd' => 0, 'pc' => 0];
            $account->od = $own['od'];
            $account->oc = $own['oc'];
            $account->pd = $own['pd'];
            $account->pc = $own['pc'];
        }
        foreach ($accounts->sortByDesc('depth') as $account) {
            if (! empty($account->parent_account_id) && isset($accounts[$account->parent_account_id])) {
                $parent = $accounts[$account->parent_account_id];
                $parent->od += $account->od;
                $parent->oc += $account->oc;
                $parent->pd += $account->pd;
                $parent->pc += $account->pc;
            }
        }

        return $accounts;
    }

    /** Balance of an account in its normal direction (debit for assets / expenses, credit otherwise) */
    public static function natural($account, $debit, $credit)
    {
        return in_array($account->account_primary_type, self::DEBIT_NATURE) ? $debit - $credit : $credit - $debit;
    }

    /**
     * Lines of one or several accounts in a period, with the balance after each line.
     *
     * @return array ['query' => builder, 'opening' => , 'total_debit' => , 'total_credit' => , 'closing' => ]
     *               balances are debit - credit
     */
    public function statement($business_id, array $account_ids, $start, $end)
    {
        $account_ids = array_values(array_filter(array_map('intval', $account_ids)));
        $account_ids = empty($account_ids) ? [0] : $account_ids;

        $base = function () use ($business_id, $account_ids) {
            return DB::table('accounting_accounts_transactions as t')
                ->join('accounting_accounts as a', 'a.id', '=', 't.accounting_account_id')
                ->where('a.business_id', $business_id)
                ->whereIn('t.accounting_account_id', $account_ids);
        };

        $opening = 0;
        if (! empty($start)) {
            $opening = (float) $base()->where('t.operation_date', '<', $start.' 00:00:00')
                ->sum(DB::raw("IF(t.type = 'debit', t.amount, -t.amount)"));
        }

        $period = $base()
            ->when(! empty($start), fn ($q) => $q->where('t.operation_date', '>=', $start.' 00:00:00'))
            ->when(! empty($end), fn ($q) => $q->where('t.operation_date', '<=', $end.' 23:59:59'));

        $totals = (clone $period)->selectRaw("SUM(IF(t.type = 'debit', t.amount, 0)) as d, SUM(IF(t.type = 'credit', t.amount, 0)) as c")->first();
        $total_debit = (float) ($totals->d ?? 0);
        $total_credit = (float) ($totals->c ?? 0);

        $rows = $period
            ->leftJoin('accounting_acc_trans_mappings as m', 'm.id', '=', 't.acc_trans_mapping_id')
            ->leftJoin('transactions as tr', 'tr.id', '=', 't.transaction_id')
            ->leftJoin('users as u', 'u.id', '=', 't.created_by')
            ->leftJoin('accounting_cost_centers as cc', 'cc.id', '=', 't.cost_center_id')
            ->select([
                't.id', 't.operation_date', 't.sub_type', 't.type', 't.amount', 't.acc_trans_mapping_id',
                't.transaction_id', 'a.gl_code', 'a.name as account_name',
                'm.ref_no as doc_ref', 'm.type as doc_type', 'tr.invoice_no', 'tr.ref_no as transaction_ref',
                DB::raw('COALESCE(m.note, t.note) as note'),
                DB::raw(app()->getLocale() == 'ar' ? 'cc.ar_name as cost_center_name' : 'COALESCE(cc.en_name, cc.ar_name) as cost_center_name'),
                DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as added_by"),
                DB::raw("IF(t.type = 'debit', t.amount, 0) as debit"),
                DB::raw("IF(t.type = 'credit', t.amount, 0) as credit"),
            ])
            ->selectRaw("? + SUM(IF(t.type = 'debit', t.amount, -t.amount)) OVER (ORDER BY t.operation_date, t.id) as balance", [$opening]);

        $query = DB::query()->fromSub($rows, 'st')->orderBy('operation_date')->orderBy('id');

        return [
            'query' => $query,
            'opening' => $opening,
            'total_debit' => $total_debit,
            'total_credit' => $total_credit,
            'closing' => $opening + $total_debit - $total_credit,
        ];
    }

    /** Title of a statement line: the kind of document and its number */
    public static function lineTitle($row)
    {
        $sub_type = (string) $row->sub_type;
        if (str_starts_with($sub_type, 'auto_')) {
            $key = 'accounting::lang.autoMigration.'.substr($sub_type, 5);
            $label = Lang::has($key) ? __($key) : substr($sub_type, 5);
            $label = __('accounting::lang.auto_entry_label', ['type' => $label]);
        } elseif ($sub_type == self::OPENING_SUB_TYPE) {
            $label = __('accounting::lang.opening_balance');
        } elseif (Lang::has('accounting::lang.'.$sub_type)) {
            $label = __('accounting::lang.'.$sub_type);
        } else {
            $label = $sub_type;
        }

        // A payment shows its own voucher number and the invoice it pays
        if ($sub_type == 'auto_payment' && ! empty($row->doc_ref)) {
            $ref = $row->doc_ref.($row->invoice_no ? ' ← '.$row->invoice_no : '');
        } else {
            $ref = $row->invoice_no ?: ($row->doc_ref ?: $row->transaction_ref);
        }

        return [$label, $ref];
    }

    /**
     * DataTables response of a statement: one row per line with the running balance, and the
     * opening / period / closing summary in the json.
     */
    public function statementDataTable(array $statement, $util)
    {
        $summary = [];
        foreach (['opening', 'closing'] as $key) {
            $side = self::sideLabel($statement[$key]);
            $summary[$key] = $util->num_f($side['amount'], true).($side['side'] ? ' '.$side['side'] : '');
        }
        $summary['total_debit'] = $util->num_f($statement['total_debit'], true);
        $summary['total_credit'] = $util->num_f($statement['total_credit'], true);

        return DataTables::of($statement['query'])
            ->editColumn('operation_date', function ($row) use ($util) {
                return str_starts_with((string) $row->operation_date, '0000') || empty($row->operation_date)
                    ? '-' : $util->format_date($row->operation_date, true);
            })
            ->addColumn('description', function ($row) {
                [$label, $ref] = self::lineTitle($row);
                $html = '<b>'.e($label).'</b>';
                if (! empty($ref)) {
                    $html .= '<br><small>'.e($ref).'</small>';
                }
                if ($row->doc_type == 'journal_entry' && ! empty($row->acc_trans_mapping_id)) {
                    $html .= ' <a href="#" class="btn-modal no-print" data-container="#printJournalEntry" data-href="'
                        .action([\Modules\Accounting\Http\Controllers\JournalEntryController::class, 'print'], [$row->acc_trans_mapping_id])
                        .'"><i class="fa fa-print"></i></a>';
                }

                return $html;
            })
            ->editColumn('note', fn ($row) => e((string) $row->note))
            ->editColumn('debit', function ($row) use ($util) {
                return $row->debit > 0 ? '<span class="debit" data-orig-value="'.$row->debit.'">'.$util->num_f($row->debit, true).'</span>' : '';
            })
            ->editColumn('credit', function ($row) use ($util) {
                return $row->credit > 0 ? '<span class="credit" data-orig-value="'.$row->credit.'">'.$util->num_f($row->credit, true).'</span>' : '';
            })
            ->editColumn('balance', function ($row) use ($util) {
                $side = self::sideLabel($row->balance);

                return '<span style="white-space:nowrap">'.$util->num_f($side['amount'], true).'</span>'
                    .($side['side'] ? ' <small class="text-muted">'.$side['side'].'</small>' : '');
            })
            ->filterColumn('description', function ($query, $keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('invoice_no', 'like', "%{$keyword}%")->orWhere('doc_ref', 'like', "%{$keyword}%");
                });
            })
            ->with(['summary' => $summary])
            ->rawColumns(['description', 'debit', 'credit', 'balance'])
            ->make(true);
    }

    /** "1,000.00 debit" / "1,000.00 credit" for a debit - credit balance */
    public static function sideLabel($balance)
    {
        $balance = round((float) $balance, 2);
        if ($balance == 0) {
            return ['amount' => 0, 'side' => ''];
        }

        return [
            'amount' => abs($balance),
            'side' => $balance > 0 ? __('accounting::lang.debit') : __('accounting::lang.credit'),
        ];
    }
}
