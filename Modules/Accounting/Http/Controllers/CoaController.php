<?php

namespace Modules\Accounting\Http\Controllers;

use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;

use App\Utils\ModuleUtil;
use Carbon\Carbon;
use DB;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB as FacadesDB;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\AccountingAccountType;
use Modules\Accounting\Entities\OpeningBalance;
use Modules\Accounting\Utils\AccountingUtil;
use Modules\Accounting\Utils\FinancialReports;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class CoaController extends Controller
{
    use AuthorizesAccounting;

    protected $accountingUtil;

    /**
     * Constructor
     *
     * @return void
     */
    public function __construct(AccountingUtil $accountingUtil, ModuleUtil $moduleUtil)
    {
        $this->accountingUtil = $accountingUtil;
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

        $this->authorizeAccounting(['accounting.manage_accounts']);

        $cost_goods_sold_check =  AccountingAccountType::where('name', 'cost_goods_sold')->first();
        if (!$cost_goods_sold_check) {
            $cost_goods_sold= AccountingAccountType::create([
                'name' => 'cost_goods_sold',
                'created_by' => Auth::user()->id,
                'account_primary_type' => 'cost_goods_sold',
                'account_type' => 'sub_type',
            ]);
            AccountingAccount::create([
                'name' => 'cost_goods_sold',
                'business_id' => $business_id,
                'account_primary_type' => 'cost_goods_sold',
                'account_sub_type_id' => $cost_goods_sold->id,
                'detail_type_id' => null,
                'gl_code' => '5101',
                'status' => 'active',
                'created_by' =>Auth::user()->id,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
        }




        $account_types = AccountingAccountType::accounting_primary_type();

        $account_GLC = [];
        foreach ($account_types as $k => $v) {
            $account_types[$k] = $v['label'];
            $account_GLC[$k] = $v['GLC'];
        }

        // foreach ($account_types as $k => $v) {
        //     $account_types[$k] = $v['label'];
        // }

        if (request()->ajax()) {
            $balance_formula = $this->accountingUtil->balanceFormula('AA');

            $withBalance = function ($query) use ($balance_formula) {
                $query->select([
                    DB::raw("(SELECT $balance_formula from accounting_accounts_transactions AS AAT
                                        JOIN accounting_accounts AS AA ON AAT.accounting_account_id = AA.id
                                        WHERE AAT.accounting_account_id = accounting_accounts.id) AS balance"),
                    'accounting_accounts.*',
                ])->orderBy('gl_code');
            };

            $query = AccountingAccount::where('business_id', $business_id)
                ->whereNull('parent_account_id')
                ->with([
                    'child_accounts' => $withBalance,
                    'child_accounts.child_accounts' => $withBalance,
                    'child_accounts.child_accounts.child_accounts' => $withBalance,
                    'child_accounts.child_accounts.child_accounts.child_accounts' => $withBalance,
                    'child_accounts.detail_type',
                    'child_accounts.account_sub_type',
                    'child_accounts.child_accounts.detail_type',
                    'child_accounts.child_accounts.account_sub_type',
                    'child_accounts.child_accounts.child_accounts.detail_type',
                    'child_accounts.child_accounts.child_accounts.account_sub_type',
                    'child_accounts.child_accounts.child_accounts.child_accounts.detail_type',
                    'child_accounts.child_accounts.child_accounts.child_accounts.account_sub_type',
                    'detail_type',
                    'account_sub_type',
                ])
                ->select([
                    DB::raw("(SELECT $balance_formula
                                    FROM accounting_accounts_transactions AS AAT 
                                    JOIN accounting_accounts AS AA ON AAT.accounting_account_id = AA.id
                                    WHERE AAT.accounting_account_id = accounting_accounts.id) AS balance"),
                    'accounting_accounts.*',
                ]);

            if (!empty(request()->input('account_type'))) {
                $query->where('accounting_accounts.account_primary_type', request()->input('account_type'));
            }
            if (!empty(request()->input('status'))) {
                $query->where('accounting_accounts.status', request()->input('status'));
            }

            $accounts = $query->get();

            $account_exist = AccountingAccount::where('business_id', $business_id)->exists();

            if (request()->input('view_type') == 'table') {
                return view('accounting::chart_of_accounts.accounts_table')
                    ->with(compact('accounts', 'account_exist'));
            } else {
                $account_sub_types = AccountingAccountType::where('account_type', 'sub_type')
                    ->where(function ($q) use ($business_id) {
                        $q->whereNull('business_id')
                            ->orWhere('business_id', $business_id);
                    })
                    ->get();

                return view('accounting::chart_of_accounts.accounts_tree')
                    ->with(compact('accounts', 'account_exist', 'account_GLC', 'account_types', 'account_sub_types'));
            }
        }

        return view('accounting::chart_of_accounts.index')->with(compact('account_types'));
    }

    public function open_create_dialog($id)
    {
        $this->authorizeAccounting(['accounting.add_extra_accounts', 'accounting.manage_accounts']);
        $parent_accounts = $id;
        return view('accounting::chart_of_accounts.create', compact('parent_accounts'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');
        $this->authorizeAccounting(['accounting.add_extra_accounts', 'accounting.manage_accounts']);

        if (request()->ajax()) {
            $account_types = AccountingAccountType::accounting_primary_type();

            return view('accounting::chart_of_accounts.create')->with(compact('account_types'));
        }
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function createDefaultAccounts()
    {
        //check no accounts
        $business_id = request()->session()->get('user.business_id');
        $cost_goods_sold_check =  AccountingAccountType::where('name', 'cost_goods_sold')->first();
        if (!$cost_goods_sold_check) {
            AccountingAccountType::create([
                'name' => 'cost_goods_sold',
                'created_by' => Auth::user()->id,
                'account_primary_type' => 'cost_goods_sold',
                'account_type' => 'sub_type',
            ]);
        }
        $this->authorizeAccounting(['accounting.manage_accounts']);

        $user_id = request()->session()->get('user.id');

        if (AccountingAccount::where('business_id', $business_id)->doesntExist()) {
            DB::transaction(function () use ($business_id, $user_id) {
                AccountingUtil::createDefaultChart($business_id, $user_id);
            });
        }

        //redirect back
        $output = [
            'success' => 1,
            'msg' => __('lang_v1.added_success'),
        ];

        return redirect()->back()->with('status', $output);
    }

    public function getAccountDetailsType()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.manage_accounts']);

        if (request()->ajax()) {
            $account_type_id = request()->input('account_type_id');
            $detail_types_obj = AccountingAccountType::where('parent_id', $account_type_id)
                ->where(function ($q) use ($business_id) {
                    $q->whereNull('business_id')
                        ->orWhere('business_id', $business_id);
                })
                ->where('account_type', 'detail_type')
                ->get();

            $parent_accounts = AccountingAccount::where('business_id', $business_id)
                ->where('account_sub_type_id', $account_type_id)
                ->whereNull('parent_account_id')
                ->select('name as text', 'id')
                ->get();
            $parent_accounts->prepend([
                'id' => 'null',
                'text' => __('messages.please_select'),
            ]);

            $detail_types = [[
                'id' => 'null',
                'text' => __('messages.please_select'),
                'description' => '',
            ]];

            foreach ($detail_types_obj as $detail_type) {
                $detail_types[] = [
                    'id' => $detail_type->id,
                    'text' => __('accounting::lang.' . $detail_type->name),
                    'description' => !empty($detail_type->description) ?
                        __('accounting::lang.' . $detail_type->description) : '',
                ];
            }

            return [
                'detail_types' => $detail_types,
                'parent_accounts' => $parent_accounts,
            ];
        }
    }

    public function getAccountSubTypes()
    {
        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $account_primary_type = request()->input('account_primary_type');
            $sub_types_obj = AccountingAccountType::where('account_primary_type', $account_primary_type)
                ->where(function ($q) use ($business_id) {
                    $q->whereNull('business_id')
                        ->orWhere('business_id', $business_id);
                })
                ->where('account_type', 'sub_type')
                ->get();

            $sub_types = [[
                'id' => 'null',
                'text' => __('messages.please_select'),
                'show_balance' => 0,
            ]];

            foreach ($sub_types_obj as $st) {
                $sub_types[] = [
                    'id' => $st->id,
                    'text' => $st->account_type_name,
                    'show_balance' => $st->show_balance,
                ];
            }

            return [
                'sub_types' => $sub_types,
            ];
        }
    }



    public function store(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $this->authorizeAccounting(['accounting.add_extra_accounts', 'accounting.manage_accounts']);
        try {
            DB::beginTransaction();

            $input = $request->only([
                'name',
                'account_category',
                'parent_account_id'
            ]);
            $account_account = AccountingAccount::where('business_id', $business_id)
                ->findOrFail($input['parent_account_id']);
            $input['account_primary_type'] = $account_account->account_primary_type;
            $input['account_sub_type_id'] = $account_account->account_sub_type_id;
            $input['detail_type_id'] = $account_account->detail_type_id;
            $input['created_by'] = auth()->user()->id;
            $input['business_id'] = $request->session()->get('user.business_id');
            $input['status'] = 'active';
            $input['gl_code'] = AccountingUtil::next_GLC($input['parent_account_id'], $business_id);
            $account_type = AccountingAccountType::find($input['account_sub_type_id']);
            $account = AccountingAccount::create($input);
            // return $input;
            if (!empty($account_type) && $account_type->show_balance == 1 && !empty($request->input('balance'))) {
                // Opening balance, posted as a balanced document (counter line on opening balance equity)
                $type = in_array($input['account_primary_type'], ['asset', 'expenses']) ? 'debit' : 'credit';
                $operation_date = !empty($request->input('balance_as_of')) ?
                    $this->accountingUtil->uf_date($request->input('balance_as_of')) : null;
                $this->accountingUtil->createOpeningBalance(
                    $business_id,
                    $account->id,
                    $type,
                    $this->accountingUtil->num_uf($request->input('balance')),
                    auth()->user()->id,
                    $operation_date
                );
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::emergency("File:" . $e->getFile() . "Line:" . $e->getLine() . "Message:" . $e->getMessage());
            return redirect()->back()->with([
                'success' => false,
                'msg' => __("messages.something_went_wrong")
            ]);
        }

        return redirect()->back();
    }

    /**
     * Show the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function show($id) {}

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit($id)
    {
        $business_id = request()->session()->get('user.business_id');
        $this->authorizeAccounting(['accounting.edit_accounts', 'accounting.manage_accounts']);

        if (request()->ajax()) {
            $account = AccountingAccount::where('business_id', $business_id)
                ->with(['detail_type'])
                ->findOrFail($id);

            $account_types = AccountingAccountType::accounting_primary_type();
            $account_sub_types = AccountingAccountType::where('account_primary_type', $account->account_primary_type)
                ->where('account_type', 'sub_type')
                ->where(function ($q) use ($business_id) {
                    $q->whereNull('business_id')
                        ->orWhere('business_id', $business_id);
                })
                ->get();
            $account_detail_types = AccountingAccountType::where('parent_id', $account->account_sub_type_id)
                ->where('account_type', 'detail_type')
                ->where(function ($q) use ($business_id) {
                    $q->whereNull('business_id')
                        ->orWhere('business_id', $business_id);
                })
                ->get();

            $parent_accounts = AccountingAccount::where('business_id', $business_id)
                ->where('account_sub_type_id', $account->account_sub_type_id)
                ->whereNull('parent_account_id')
                ->get();

            return view('accounting::chart_of_accounts.edit')->with(compact(
                'account_types',
                'account',
                'account_sub_types',
                'account_detail_types',
                'parent_accounts'
            ));
        }
    }

    /**
     * Update the specified resource in storage.
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function update(Request $request, $id)
    {
        $business_id = $request->session()->get('user.business_id');
        $this->authorizeAccounting(['accounting.edit_accounts', 'accounting.manage_accounts']);

        try {
            DB::beginTransaction();

            $input = $request->only([
                'name',
                'account_category'
            ]);

            $account = AccountingAccount::where('business_id', $business_id)->findOrFail($id);
            $account->update($input);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::emergency("File:" . $e->getFile() . "Line:" . $e->getLine() . "Message:" . $e->getMessage());
            return redirect()->back()->with([
                'success' => false,
                'msg' => __("messages.something_went_wrong")
            ]);
        }

        return redirect()->back();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function destroy($id)
    {
        //
    }

    public function activateDeactivate($id)
    {
        $business_id = request()->session()->get('user.business_id');
        $this->authorizeAccounting(['accounting.active_accounts', 'accounting.manage_accounts']);

        if (request()->ajax()) {
            $account = AccountingAccount::where('business_id', $business_id)
                ->findOrFail($id);

            $account->status = $account->status == 'active' ? 'inactive' : 'active';
            $account->save();

            $msg = $account->status == 'active' ? __('accounting::lang.activated_successfully') :
                __('accounting::lang.deactivated_successfully');
            $output = [
                'success' => 1,
                'msg' => $msg,
            ];

            return $output;
        }
    }

    /**
     * Displays the ledger of the account
     *
     * @param  int  $account_id
     * @return Response
     */
    /**
     * Account statement: the lines of an account (and of its sub accounts for a parent account)
     * with the balance before the period and the balance after each line.
     */
    public function ledger($account_id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.view_ledger', 'accounting.manage_accounts']);

        $account = AccountingAccount::where('business_id', $business_id)
            ->with(['account_sub_type', 'detail_type'])
            ->findorFail($account_id);

        $reports = app(FinancialReports::class);
        $account_ids = $this->statementAccountIds($reports, $business_id, $account->id);

        if (request()->ajax()) {
            $statement = $reports->statement(
                $business_id,
                $account_ids,
                $reports->validDate(request()->input('start_date')),
                $reports->validDate(request()->input('end_date'))
            );

            return $reports->statementDataTable($statement, $this->accountingUtil);
        }

        $current = $reports->statement($business_id, $account_ids, null, null);
        $current_bal = FinancialReports::sideLabel($current['closing']);
        $is_parent = count($account_ids) > 1 || ! in_array($account->id, $account_ids);
        $period = $reports->period($business_id);

        return view('accounting::chart_of_accounts.ledger')
            ->with(compact('account', 'current_bal', 'is_parent', 'period'));
    }

    /** The account itself, or all its sub accounts when it is a parent account */
    protected function statementAccountIds(FinancialReports $reports, $business_id, $account_id)
    {
        $accounts = $reports->accounts($business_id);
        $ids = [];
        $stack = [$account_id];
        while (! empty($stack)) {
            $id = array_pop($stack);
            if (! isset($accounts[$id])) {
                continue;
            }
            $ids[] = $id;
            foreach ($accounts[$id]->children as $child) {
                $stack[] = $child;
            }
        }

        return $ids;
    }

    public function ledgerPrint($account_id)
    {
        $business_id = request()->session()->get('user.business_id');
        $this->authorizeAccounting(['accounting.view_ledger', 'accounting.manage_accounts', 'accounting.view_reports']);

        $account = AccountingAccount::where('business_id', $business_id)
            ->with(['account_sub_type', 'detail_type'])
            ->findorFail($account_id);

        $reports = app(FinancialReports::class);
        $start_date = $reports->validDate(request()->input('start_date'));
        $end_date = $reports->validDate(request()->input('end_date'));
        $statement = $reports->statement($business_id, $this->statementAccountIds($reports, $business_id, $account->id), $start_date, $end_date);
        $transactions = $statement['query']->get();

        return view('accounting::report.ledger-print', compact('account', 'transactions', 'statement', 'start_date', 'end_date'));
    }

    public function viewImporte_accounts()
    {
        if (! $this->accountingAllowed(['accouning.import_accounts'])) {
            return redirect()->route('home')->with('status', [
                'success' => false,
                'msg' => __('message.unauthorized'),
            ]);
        }
        return view('accounting::chart_of_accounts.import_accounts');
    }


    public function importe_accounts(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');

        if (! $this->accountingAllowed(['accouning.import_accounts'])) {
            return redirect()->route('home')->with('status', [
                'success' => false,
                'msg' => __('message.unauthorized'),
            ]);
        }

        try {

            if ($request->hasFile('accounts_csv')) {
                $file = $request->file('accounts_csv');
                $parsed_array = Excel::toArray([], $file);
                $accounts_csv = array_splice($parsed_array[0], 1);
                FacadesDB::beginTransaction();
                $business_id = request()->session()->get('user.business_id');

                $user_id = request()->session()->get('user.id');

                foreach ($accounts_csv as  $value) {


                    if (!$value[0] || !$value[1] || !$value[2]  || !$value[3] || !$value[4]) {
                        continue;
                    } else {
                        $accountingAccountType = AccountingAccountType::where('name', $value[4])->first();
                        if (!$accountingAccountType || AccountingAccount::where('business_id', $business_id)->where('gl_code', $value[3])->exists()) {
                            continue;
                        } else {

                            AccountingAccount::create([
                                'name' => $value[0],
                                'business_id' => $business_id,

                                'account_primary_type' => $value[2],
                                'account_sub_type_id' => $accountingAccountType->id,
                                'detail_type_id' =>  $accountingAccountType->account_type == 'sub_type' ? null : AccountingAccountType::find($accountingAccountType->parent_id)->id,
                                'gl_code' => $value[3],
                                'status' => 'active',
                                'created_by' => $user_id,
                                'created_at' => Carbon::now(),
                                'updated_at' => Carbon::now(),
                            ]);
                        }
                    }
                }

                DB::commit();

                return redirect()->back()
                    ->with('status', [
                        'success' => 1,
                        'msg' => __('lang_v1.added_success')
                    ]);
            }
            return redirect()->back()
                ->with('status', [
                    'success' => 1,
                    'msg' => __('lang_v1.added_success')
                ]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

            return redirect()->back()
                ->with('status', [
                    'success' => 0,
                    'msg' => __('messages.something_went_wrong'),
                ]);
        }
    }
}