<?php

namespace Modules\Accounting\Http\Controllers;

use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;

use App\BusinessLocation;
use App\Contact;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Lang;
use Illuminate\Http\Request;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccountType;
use Modules\Accounting\Entities\CostCenter;
use Modules\Accounting\Utils\AccountingUtil;
use Modules\Accounting\Utils\FinancialReports;
use Yajra\DataTables\Facades\DataTables;

class ReportController extends Controller
{
    use AuthorizesAccounting;

    protected $accountingUtil;

    protected $businessUtil;

    /**
     * Constructor
     *
     * @return void
     */
    public function __construct(
        AccountingUtil $accountingUtil,
        BusinessUtil $businessUtil,
        ModuleUtil $moduleUtil
    ) {
        $this->accountingUtil = $accountingUtil;
        $this->businessUtil = $businessUtil;
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.view_reports']);

        $first_account = AccountingAccount::where('business_id', $business_id)
            ->where('status', 'active')
            ->first();
        $first_contact = Contact::where('business_id', $business_id)
            ->whereIn('type', ['customer', 'converted', 'draft', 'qualified', 'supplier'])->active()->first();


        $ledger_url = null;
        $customers_suppliers_statement_url = null;
        if (! empty($first_account)) {
            $ledger_url = route('accounting.ledger', $first_account);
            $customers_suppliers_statement_url = route('accounting.customersSuppliersStatement', $first_contact);
        }


        return view('accounting::report.index')
            ->with(compact('ledger_url', 'customers_suppliers_statement_url'));
    }

    /**
     * Trial balance: balance before the period, movements of the period and closing balance of
     * each account. Parent accounts (level filter) show the totals of their children.
     */
    public function trialBalance(Request $request)
    {
        $this->authorizeAccounting(['accounting.view_reports']);

        $business_id = request()->session()->get('user.business_id');
        $reports = app(FinancialReports::class);
        $accounts = $reports->accounts($business_id);

        if (! request()->ajax()) {
            $accounts_array = [];
            foreach (AccountingAccountType::accounting_primary_type() as $key => $account_type) {
                $accounts_array[$key] = $account_type['label'];
            }
            $levelsArray = [null => __('accounting::lang.posting_accounts_only')];
            for ($i = 1; $i <= max(1, (int) $accounts->max('depth')); $i++) {
                $levelsArray[$i] = __('accounting::lang.level_n', ['level' => $i]);
            }
            $period = $reports->period($business_id);

            return view('accounting::report.trial_balance')
                ->with(compact('levelsArray', 'accounts_array', 'period'));
        }

        $period = $reports->period($business_id, $request->input('start_date'), $request->input('end_date'));
        $with_zero_balances = (int) $request->input('with_zero_balances', 0) === 1;
        $aggregated = (int) $request->input('aggregated', 0) === 1;
        $level = $aggregated ? 1 : (int) $request->input('level_filter');
        $types = array_filter((array) $request->input('choose_accounts_select', []));

        $reports->rollUp($accounts, $reports->movements($business_id, $period['start'], $period['end']));

        $rows = [];
        $totals = array_fill_keys(['od', 'oc', 'pd', 'pc', 'cd', 'cc'], 0);
        $check = array_fill_keys(['od', 'oc', 'pd', 'pc', 'cd', 'cc'], 0);
        foreach ($accounts as $account) {
            $opening = round($account->od - $account->oc, 2);
            $closing = round($opening + $account->pd - $account->pc, 2);
            // "+ 0" turns -0 into 0
            $values = [
                'od' => $opening > 0 ? $opening : 0, 'oc' => $opening < 0 ? -$opening + 0 : 0,
                'pd' => round($account->pd, 2) + 0, 'pc' => round($account->pc, 2) + 0,
                'cd' => $closing > 0 ? $closing : 0, 'cc' => $closing < 0 ? -$closing + 0 : 0,
            ];

            // The balance check always covers the whole ledger (main accounts)
            if ($account->depth == 1) {
                foreach ($values as $key => $value) {
                    $check[$key] += $value;
                }
            }

            $shown = $level > 0
                ? ($account->depth == $level || ($account->depth < $level && $account->is_leaf))
                : $account->is_leaf;
            if (! $shown || (! empty($types) && ! $this->matchesPrimaryType($account->account_primary_type, $types))) {
                continue;
            }
            if (! $with_zero_balances && array_sum($values) == 0) {
                continue;
            }

            foreach ($values as $key => $value) {
                $totals[$key] += $value;
            }
            $rows[] = (object) [
                'id' => $account->id,
                'gl_code' => (string) $account->gl_code,
                'name' => $account->name,
                'depth' => $account->depth,
                'is_leaf' => $account->is_leaf,
                'debit_opening_balance' => $values['od'],
                'credit_opening_balance' => $values['oc'],
                'debit_balance' => $values['pd'],
                'credit_balance' => $values['pc'],
                'closing_debit_balance' => $values['cd'],
                'closing_credit_balance' => $values['cc'],
            ];
        }
        usort($rows, fn ($a, $b) => strcmp($a->gl_code, $b->gl_code));

        $difference = round($check['cd'] - $check['cc'], 2);
        $period_label = $this->accountingUtil->format_date($period['start']).' ~ '.$this->accountingUtil->format_date($period['end']);
        $ledger_query = '?start_date='.$period['start'].'&end_date='.$period['end'];

        return DataTables::of(collect($rows))
            ->editColumn('name', function ($row) {
                $name = e($row->name);

                return $row->is_leaf ? $name : '<b>'.$name.'</b>';
            })
            ->addColumn('action', function ($row) use ($ledger_query) {
                return '<button type="button" class="btn btn-info btn-xs btn-modal" data-container="#printledger" data-href="'
                    .action([CoaController::class, 'ledgerPrint'], [$row->id]).$ledger_query.'">'
                    .__('accounting::lang.account_statement').'</button>';
            })
            ->with([
                'totalDebitOpeningBalance' => round($totals['od'], 2),
                'totalCreditOpeningBalance' => round($totals['oc'], 2),
                'totalDebitBalance' => round($totals['pd'], 2),
                'totalCreditBalance' => round($totals['pc'], 2),
                'totalClosingDebitBalance' => round($totals['cd'], 2),
                'totalClosingCreditBalance' => round($totals['cc'], 2),
                'period_label' => $period_label,
                'is_balanced' => $difference == 0,
                'balance_message' => $difference == 0 ? '' : __('accounting::lang.trial_balance_unbalanced', [
                    'difference' => $this->accountingUtil->num_f(abs($difference), true),
                    'debit' => $this->accountingUtil->num_f($check['cd'], true),
                    'credit' => $this->accountingUtil->num_f($check['cc'], true),
                ]),
            ])
            ->rawColumns(['name', 'action'])
            ->make(true);
    }

    /** "expense" also matches "expenses" (filter values of the account type select) */
    protected function matchesPrimaryType($primary_type, array $types)
    {
        foreach ($types as $type) {
            if (str_starts_with((string) $primary_type, (string) $type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Balance sheet at a date: cumulative balances from the beginning, with the profit of
     * previous years and of the current financial year in equity.
     */
    public function balanceSheet()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.view_reports']);

        $reports = app(FinancialReports::class);
        $as_of = $reports->validDate(request()->input('end_date')) ?: \Carbon::now()->format('Y-m-d');
        $fy_start = $reports->financialYearStart($business_id, $as_of);

        $accounts = $reports->accounts($business_id);
        $max_level = max(1, (int) $accounts->max('depth'));
        $level = (int) request()->input('level', min(3, $max_level));
        $level = max(1, min($level, $max_level));

        // Opening part = before the financial year, period part = the financial year up to the date
        $reports->rollUp($accounts, $reports->movements($business_id, $fy_start, $as_of));

        $sections = [];
        $totals = ['asset' => 0, 'liability' => 0, 'equity' => 0];
        foreach (array_keys($totals) as $type) {
            $rows = [];
            foreach ($accounts->where('account_primary_type', $type)->sortBy(fn ($a) => (string) $a->gl_code) as $account) {
                $balance = round(FinancialReports::natural($account, $account->od + $account->pd, $account->oc + $account->pc), 2);
                if ($account->depth == 1 || (empty($account->parent_account_id))) {
                    $totals[$type] += $balance;
                }
                if ($account->depth > $level || $balance == 0) {
                    continue;
                }
                $rows[] = (object) [
                    'gl_code' => $account->gl_code,
                    'name' => $account->name,
                    'depth' => $account->depth,
                    'is_leaf' => $account->is_leaf || $account->depth == $level,
                    'balance' => $balance,
                ];
            }
            $sections[$type] = $rows;
        }

        // Profit = income - expenses of the profit and loss accounts (main accounts only)
        $previous_profit = 0;
        $current_profit = 0;
        foreach ($accounts->filter(fn ($a) => $a->depth == 1 && in_array($a->account_primary_type, FinancialReports::PROFIT_LOSS_TYPES)) as $account) {
            $previous_profit += $account->oc - $account->od;
            $current_profit += $account->pc - $account->pd;
        }
        $previous_profit = round($previous_profit, 2);
        $current_profit = round($current_profit, 2);

        $total_assets = round($totals['asset'], 2);
        $total_liabilities = round($totals['liability'], 2);
        $total_equity = round($totals['equity'] + $previous_profit + $current_profit, 2);
        $difference = round($total_assets - $total_liabilities - $total_equity, 2);

        $levels = [];
        for ($i = 1; $i <= $max_level; $i++) {
            $levels[$i] = __('accounting::lang.level_n', ['level' => $i]);
        }

        return view('accounting::report.balance_sheet')->with(compact(
            'sections', 'as_of', 'fy_start', 'level', 'levels', 'previous_profit', 'current_profit',
            'total_assets', 'total_liabilities', 'total_equity', 'difference'
        ));
    }

    public function accountReceivableAgeingReport()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.view_reports']);

        $location_id = request()->input('location_id', null);

        $report_details = $this->accountingUtil->getAgeingReport($business_id, 'sell', 'contact', $location_id);

        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('accounting::report.account_receivable_ageing_report')
            ->with(compact('report_details', 'business_locations'));
    }

    public function accountPayableAgeingReport()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.view_reports']);

        $location_id = request()->input('location_id', null);
        $report_details = $this->accountingUtil->getAgeingReport(
            $business_id,
            'purchase',
            'contact',
            $location_id
        );
        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('accounting::report.account_payable_ageing_report')
            ->with(compact('report_details', 'business_locations'));
    }

    public function accountReceivableAgeingDetails()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.view_reports']);

        $location_id = request()->input('location_id', null);

        $report_details = $this->accountingUtil->getAgeingReport(
            $business_id,
            'sell',
            'due_date',
            $location_id
        );

        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('accounting::report.account_receivable_ageing_details')
            ->with(compact('business_locations', 'report_details'));
    }

    public function accountPayableAgeingDetails()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.view_reports']);

        $location_id = request()->input('location_id', null);

        $report_details = $this->accountingUtil->getAgeingReport(
            $business_id,
            'purchase',
            'due_date',
            $location_id
        );

        $business_locations = BusinessLocation::forDropdown($business_id, true);

        return view('accounting::report.account_payable_ageing_details')
            ->with(compact('business_locations', 'report_details'));
    }


    /**
     * Statement of a customer / supplier from its own ledger account(s) in the chart, with the
     * balance before the period and the balance after each line.
     */
    public function customersSuppliersStatement($contact_id, Request $request)
    {
        $this->authorizeAccounting(['accounting.view_reports']);

        $business_id = request()->session()->get('user.business_id');

        $contact = Contact::where('business_id', $business_id)
            ->whereIn('type', ['customer', 'both', 'supplier', 'converted', 'draft', 'qualified'])
            ->findOrFail($contact_id);

        $account_ids = array_values(array_filter([$contact->accounting_account_id, $contact->supplier_accounting_account_id]));
        $reports = app(FinancialReports::class);

        if ($request->ajax()) {
            $statement = $reports->statement(
                $business_id,
                $account_ids,
                $reports->validDate($request->input('start_date')),
                $reports->validDate($request->input('end_date'))
            );

            return $reports->statementDataTable($statement, $this->accountingUtil);
        }

        $contact_accounts = AccountingAccount::where('business_id', $business_id)->whereIn('id', $account_ids)
            ->get(['id', 'gl_code', 'name']);
        $current = $reports->statement($business_id, $account_ids, null, null);
        $current_bal = FinancialReports::sideLabel($current['closing']);
        $contact_dropdown = Contact::customersSuppliersDropdown($business_id);
        $period = $reports->period($business_id);

        return view('accounting::chart_of_accounts.customers-suppliers-statement')
            ->with(compact('contact', 'contact_dropdown', 'contact_accounts', 'current_bal', 'period'));
    }


    public function incomeStatement()
    {
        $this->authorizeAccounting(['accounting.view_reports']);
        $business_id = request()->session()->get('user.business_id');

        $reports = app(FinancialReports::class);
        $period = $reports->period($business_id, request()->input('start_date'), request()->input('end_date'));
        $start_date = $period['start'];
        $end_date = $period['end'];

        $cost_centers = CostCenter::where('business_id', $business_id)->orderBy('account_center_number')->get()
            ->mapWithKeys(fn ($c) => [$c->id => $c->account_center_number.' - '.(app()->getLocale() == 'ar' ? $c->ar_name : ($c->en_name ?: $c->ar_name))]);
        $cost_center_id = (int) request()->input('cost_center_id');
        if (! isset($cost_centers[$cost_center_id])) {
            $cost_center_id = null;
        }

        $movements = $reports->movements($business_id, $start_date, $end_date, $cost_center_id);
        $accounts = collect();
        foreach ($reports->accounts($business_id)->sortBy(fn ($a) => (string) $a->gl_code) as $account) {
            if (! in_array($account->account_primary_type, FinancialReports::PROFIT_LOSS_TYPES) || empty($movements[$account->id])) {
                continue;
            }
            $movement = $movements[$account->id];
            if (round($movement['pd'], 2) == 0 && round($movement['pc'], 2) == 0) {
                continue;
            }
            $accounts->push((object) [
                'name' => $account->name,
                'gl_code' => $account->gl_code,
                'acc_type' => $account->account_primary_type,
                'debit_balance' => $movement['pd'],
                'credit_balance' => $movement['pc'],
            ]);
        }

        foreach ($accounts as $account) {
            $account->section = $this->incomeStatementSection($account);
        }

        $data = $this->getIcomeStatementData($accounts);

        return view('accounting::report.income-statement')
            ->with(compact('accounts', 'start_date', 'end_date', 'data', 'cost_centers', 'cost_center_id'));
    }

    private function incomeStatementSection($account)
    {
        $type = $account->acc_type ?? null;
        $gl = (string) $account->gl_code;

        if ($type === 'income') {
            return str_starts_with($gl, '43') ? 'other_income' : 'revenue';
        }

        if ($type === 'cost_goods_sold' || (in_array($type, ['expense', 'expenses']) && str_starts_with($gl, '51'))) {
            return 'cogs';
        }

        if (in_array($type, ['expense', 'expenses'])) {
            if (str_starts_with($gl, '55') || str_starts_with($gl, '56') || str_starts_with($gl, '23')) {
                return 'other_expense';
            }

            return 'operating_expense';
        }

        return null;
    }

    public function getIcomeStatementData($accounts)
    {
        $cost_of_revenue = 0;
        $total_expense = 0;
        $revenue_net = 0;
        $total_other_income = 0;
        $total_other_expense = 0;

        foreach ($accounts as $account) {
            $section = $account->section ?? $this->incomeStatementSection($account);
            $debit = $account->debit_balance;
            $credit = $account->credit_balance;

            if ($section === 'revenue') {
                $revenue_net += $credit - $debit;
            } elseif ($section === 'cogs') {
                $cost_of_revenue += $debit - $credit;
            } elseif ($section === 'operating_expense') {
                $total_expense += $debit - $credit;
            } elseif ($section === 'other_income') {
                $total_other_income += $credit - $debit;
            } elseif ($section === 'other_expense') {
                $total_other_expense += $debit - $credit;
            }
        }

        $gross_profit = $revenue_net - $cost_of_revenue;
        $operation_income = $gross_profit - $total_expense;
        // Net profit before zakat / income tax: the sales tax (VAT) rate is not an income tax
        $net_income = $operation_income + $total_other_income - $total_other_expense;

        return (object) [
            'gross_profit' => $gross_profit,
            'operation_income' => $operation_income,
            'net_income' => $net_income,
            'revenue_net' => $revenue_net,
            'cost_of_revenue' => $cost_of_revenue,
            'total_expense' => $total_expense,
            'total_other_income' => $total_other_income,
            'total_other_expense' => $total_other_expense,
        ];
    }

}