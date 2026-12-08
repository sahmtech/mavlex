<?php

namespace Modules\Accounting\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;
use Modules\Accounting\Utils\AccountingUtil;
use Yajra\DataTables\Facades\DataTables;

/**
 * Opening balances.
 *
 * Every opening balance is posted as a balanced document: the account line plus an automatic
 * opposite line on the "opening balances" equity account (see AccountingUtil::createOpeningBalance).
 */
class OpeningBalanceController extends Controller
{
    use AuthorizesAccounting;

    protected $moduleUtil;

    protected $accountingUtil;

    public function __construct(ModuleUtil $moduleUtil, AccountingUtil $accountingUtil)
    {
        $this->moduleUtil = $moduleUtil;
        $this->accountingUtil = $accountingUtil;
    }

    /**
     * Restricts a query on accounting_accounts_transactions to the business' opening balance lines,
     * excluding the automatic counter lines.
     */
    private function openingBalanceLines($business_id)
    {
        return AccountingAccountsTransaction::where('sub_type', 'opening_balance')
            ->where(function ($q) {
                $q->whereNull('map_type')->orWhere('map_type', '!=', AccountingUtil::OPENING_BALANCE_COUNTER);
            })
            ->whereHas('account', function ($query) use ($business_id) {
                $query->where('business_id', $business_id);
            })
            // A reversed opening balance and its reversal are history, not current balances
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('accounting_acc_trans_mappings as obm')
                    ->whereColumn('obm.id', 'accounting_accounts_transactions.acc_trans_mapping_id')
                    ->where(function ($q) {
                        $q->whereNotNull('obm.reversed_by_id')->orWhereNotNull('obm.reversal_of_id');
                    });
            });
    }

    protected function index()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.opening_balances']);

        $can_delete = $this->accountingAllowed(['accounting.OpeningBalance.delete']);
        $can_edit = $this->accountingAllowed(['accounting.opening_balances']);

        if (request()->ajax()) {
            $openingBalances = $this->openingBalanceLines($business_id)->with('account')->orderBy('id');

            return Datatables::of($openingBalances)
                ->addColumn(
                    'action',
                    function ($row) use ($can_delete, $can_edit) {
                        $html = '';
                        if ($can_edit) {
                            $html .= '<button type="button" class="btn btn-xs btn-primary edit_opening_balance"'
                                .' data-toggle="modal" data-target="#edit_opening_balance_modal"'
                                .' data-id="'.$row->id.'" data-type="'.$row->type.'"'
                                .' data-accountid="'.$row->accounting_account_id.'" data-value="'.(float) $row->amount.'">'
                                .'<i class="glyphicon glyphicon-edit"></i> '.__('messages.edit').'</button> ';
                        }
                        if ($can_delete) {
                            $deleteUrl = action('\Modules\Accounting\Http\Controllers\OpeningBalanceController@destroy', [$row->id]);
                            $html .= '<button data-href="'.$deleteUrl.'" class="btn btn-xs btn-danger delete_opening_balance_button">'
                                .'<i class="fas fa-undo"></i> '.__('accounting::lang.reverse_entry').'</button>';
                        }

                        return $html;
                    }
                )
                ->addColumn('account_name', function ($row) {
                    return e(optional($row->account)->name);
                })
                ->addColumn('account_number', function ($row) {
                    return e(optional($row->account)->gl_code);
                })
                ->addColumn('debit', function ($row) {
                    return $row->type == 'debit' ? $row->amount : 0;
                })
                ->addColumn('credit', function ($row) {
                    return $row->type == 'credit' ? $row->amount : 0;
                })
                ->rawColumns(['action'])
                ->make(true);
        }

        // Postable (leaf) balance sheet accounts of this business only
        $equity_account_id = $this->accountingUtil->getAccountingSettings($business_id)['opening_balance_equity_account_id'] ?? null;
        $sub_types = AccountingAccount::where('business_id', $business_id)
            ->whereIn('account_primary_type', ['asset', 'liability', 'equity'])
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('accounting_accounts as children')
                    ->whereColumn('children.parent_account_id', 'accounting_accounts.id');
            })
            ->when(! empty($equity_account_id), function ($q) use ($equity_account_id) {
                $q->where('id', '!=', $equity_account_id);
            })
            ->where('name', '!=', AccountingUtil::OPENING_BALANCE_EQUITY_NAME)
            ->orderBy('gl_code')
            ->get(['id', 'name', 'gl_code', 'status'])
            ->map(function ($st) {
                return [
                    'id' => $st->id,
                    'name' => $st->name.' ('.$st->gl_code.')',
                    'status' => $st->status,
                ];
            })
            ->toArray();

        return view('accounting::opening_balance.index', compact('sub_types'));
    }

    /**
     * Validates the opening balance form.
     *
     * @return array|null [account_id, type, amount] or null when invalid
     */
    private function validatedInput(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'accounting_account_id' => 'required|integer',
            'type' => 'required|in:credit,debit',
            'value' => 'required|numeric|gt:0',
        ]);

        if ($validator->fails()) {
            return null;
        }

        return [(int) $request->input('accounting_account_id'), $request->input('type'), (float) $request->input('value')];
    }

    protected function store(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.opening_balances']);

        $input = $this->validatedInput($request);
        if (empty($input)) {
            return ['success' => false, 'msg' => __('accounting::lang.invalid_opening_balance')];
        }

        try {
            DB::transaction(function () use ($business_id, $input) {
                $this->accountingUtil->createOpeningBalance($business_id, $input[0], $input[1], $input[2], auth()->user()->id);
            });
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return ['success' => false, 'msg' => $e->getMessage()];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return ['success' => false, 'msg' => \Modules\Accounting\Services\LedgerService::userMessage($e)];
        }

        return ['success' => true, 'msg' => __('lang_v1.added_success')];
    }

    public function update(Request $request, $id)
    {
        $business_id = $request->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.opening_balances']);

        $input = $this->validatedInput($request);
        if (empty($input)) {
            return ['success' => false, 'msg' => __('accounting::lang.invalid_opening_balance')];
        }

        try {
            DB::transaction(function () use ($business_id, $id, $input) {
                $this->accountingUtil->updateOpeningBalance($business_id, $id, $input[0], $input[1], $input[2], auth()->user()->id);
            });
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return ['success' => false, 'msg' => $e->getMessage()];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return ['success' => false, 'msg' => \Modules\Accounting\Services\LedgerService::userMessage($e)];
        }

        return ['success' => true, 'msg' => __('lang_v1.updated_success')];
    }

    protected function destroy($id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.OpeningBalance.delete']);

        // A posted opening balance is never deleted: it is cancelled by a reversing entry
        try {
            $reversal = DB::transaction(function () use ($business_id, $id) {
                return $this->accountingUtil->deleteOpeningBalance($business_id, $id);
            });
            $output = $reversal
                ? ['success' => true, 'msg' => __('accounting::lang.entry_reversed_success', ['ref' => $reversal->ref_no])]
                : ['success' => false, 'msg' => __('accounting::lang.opening_balance_not_found')];
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $output = ['success' => false, 'msg' => \Modules\Accounting\Services\LedgerService::userMessage($e)];
        }

        if (request()->ajax()) {
            return response()->json($output);
        }

        return redirect()->back()->with('status', $output);
    }

    protected function calcEquation()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.opening_balances']);

        // Totals of the entered balances (without the automatic counter lines), so the user sees
        // whether the entered debit and credit balances match each other.
        $credit = $this->openingBalanceLines($business_id)->where('type', 'credit')->sum('amount');
        $debt = $this->openingBalanceLines($business_id)->where('type', 'debit')->sum('amount');

        return response()->json(['credit' => $credit, 'debt' => $debt]);
    }

    public function viewImporte_openingBalance()
    {
        $this->authorizeAccounting(['accouning.import_opeining_balances']);

        return view('accounting::opening_balance.import_opening_balance');
    }

    public function importe_openingBalance(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');

        $this->authorizeAccounting(['accouning.import_opeining_balances']);

        if (! $request->hasFile('opeining_balance_csv')) {
            return redirect()->back()->with('status', [
                'success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ]);
        }

        $imported = 0;
        $row_no = 1;
        try {
            $parsed_array = Excel::toArray([], $request->file('opeining_balance_csv'));
            $rows = array_splice($parsed_array[0], 1);

            DB::beginTransaction();
            foreach ($rows as $value) {
                $row_no++;
                if (empty($value[0]) || empty($value[1]) || empty($value[2])) {
                    continue;
                }

                $account = AccountingAccount::where('business_id', $business_id)
                    ->where(function ($q) use ($value) {
                        $q->where('name', $value[0])->orWhere('gl_code', $value[0]);
                    })
                    ->first();
                if (empty($account)) {
                    throw new \InvalidArgumentException(__('accounting::lang.import_row_error', [
                        'row' => $row_no,
                        'error' => __('accounting::lang.account_not_found_in_business'),
                    ]));
                }

                $type = in_array(strtolower(trim($value[1])), ['credit', 'creditor']) ? 'credit' : 'debit';

                try {
                    $this->accountingUtil->createOpeningBalance(
                        $business_id,
                        $account->id,
                        $type,
                        (float) $this->moduleUtil->num_uf($value[2]),
                        auth()->user()->id
                    );
                } catch (\InvalidArgumentException $e) {
                    throw new \InvalidArgumentException(__('accounting::lang.import_row_error', [
                        'row' => $row_no,
                        'error' => $e->getMessage(),
                    ]));
                }
                $imported++;
            }
            DB::commit();
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            DB::rollBack();

            return redirect()->back()->with('status', ['success' => 0, 'msg' => $e->getMessage()]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->with('status', [
                'success' => 0,
                'msg' => \Modules\Accounting\Services\LedgerService::userMessage($e),
            ]);
        }

        return redirect()->back()->with('status', [
            'success' => $imported > 0 ? 1 : 0,
            'msg' => $imported > 0 ? __('lang_v1.added_success') : __('messages.something_went_wrong'),
        ]);
    }
}
