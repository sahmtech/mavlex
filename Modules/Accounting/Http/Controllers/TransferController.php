<?php

namespace Modules\Accounting\Http\Controllers;

use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;

use App\Utils\ModuleUtil;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Services\LedgerService;
use Modules\Accounting\Utils\AccountingUtil;
use Yajra\DataTables\Facades\DataTables;

class TransferController extends Controller
{
    use AuthorizesAccounting;

    /**
     * All Utils instance.
     */
    protected $util;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(Util $util, ModuleUtil $moduleUtil, AccountingUtil $accountingUtil)
    {
        $this->util = $util;
        $this->moduleUtil = $moduleUtil;
        $this->accountingUtil = $accountingUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.view_transfer']);

        $can_delete_transfer = auth()->user()->can('accounting.delete_transfer');
        $can_edit_transfer = auth()->user()->can('accounting.edit_transfer');
        $is_admin = auth()->user()->can('Admin#'.request()->session()->get('user.business_id')) ? true : false;
        $is_superadmin = auth()->user()->can('superadmin') ? true : false;
  
        if (request()->ajax()) {
            $transfers = AccountingAccTransMapping::where('accounting_acc_trans_mappings.business_id', $business_id)
                ->join('users as u', 'accounting_acc_trans_mappings.created_by', 'u.id')
                // Money leaves the "from" account (credit) and enters the "to" account (debit)
                ->join('accounting_accounts_transactions as from_transaction', function ($join) {
                    $join->on('from_transaction.acc_trans_mapping_id', '=', 'accounting_acc_trans_mappings.id')
                        ->where('from_transaction.type', 'credit');
                })
                ->join('accounting_accounts_transactions as to_transaction', function ($join) {
                    $join->on('to_transaction.acc_trans_mapping_id', '=', 'accounting_acc_trans_mappings.id')
                        ->where('to_transaction.type', 'debit');
                })
                ->join(
                    'accounting_accounts as from_account',
                    'from_transaction.accounting_account_id',
                    'from_account.id'
                )
                ->join(
                    'accounting_accounts as to_account',
                    'to_transaction.accounting_account_id',
                    'to_account.id'
                )
                ->where('accounting_acc_trans_mappings.type', 'transfer')
                ->select([
                    'accounting_acc_trans_mappings.id',
                    'accounting_acc_trans_mappings.ref_no',
                    'accounting_acc_trans_mappings.operation_date',
                    'accounting_acc_trans_mappings.note',
                    'accounting_acc_trans_mappings.reversed_by_id',
                    'accounting_acc_trans_mappings.reversal_of_id',
                    DB::raw("CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,'')) 
                            as added_by"),
                    'from_transaction.amount',
                    'from_account.name as from_account_name',
                    'to_account.name as to_account_name',
                ]);

            if (!empty(request()->start_date) && !empty(request()->end_date)) {
                $start = request()->start_date;
                $end = request()->end_date;
                $transfers->whereDate('accounting_acc_trans_mappings.operation_date', '>=', $start)
                    ->whereDate('accounting_acc_trans_mappings.operation_date', '<=', $end);
            }

            if (!empty(request()->transfer_from)) {
                $transfers->where('from_account.id', request()->transfer_from);
            }

            if (!empty(request()->transfer_to)) {
                $transfers->where('to_account.id', request()->transfer_to);
            }

            return Datatables::of($transfers)
                ->addColumn(
                    'action',
                    function ($row) use ($is_admin, $can_edit_transfer, $can_delete_transfer,$is_superadmin) {

                        $html = '<div class="btn-group">
                                <button type="button" class="btn btn-info dropdown-toggle btn-xs" 
                                    data-toggle="dropdown" aria-expanded="false">' .
                            __('messages.actions') .
                            '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                                    </span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-left" role="menu">';
                        $locked = ! empty($row->reversed_by_id) || ! empty($row->reversal_of_id);
                        if (($is_admin || $can_edit_transfer || $is_superadmin) && ! $locked) {
                            $html .= '<li>
                                <a href="#" data-href="' . action(
                                [\Modules\Accounting\Http\Controllers\TransferController::class, 'edit'],
                                [$row->id]
                            ) . '" class="btn-modal" data-container="#create_transfer_modal">
                                    <i class="fas fa-edit"></i>' . __('messages.edit') . '
                                </a>
                            </li>';
                        }
                        if (($is_admin || $can_delete_transfer || $is_superadmin) && ! $locked) {
                            $html .= '<li>
                                    <a href="#" data-href="' . action([\Modules\Accounting\Http\Controllers\TransferController::class, 'destroy'], [$row->id]) . '" class="delete_transfer_button">
                                        <i class="fas fa-undo" aria-hidden="true"></i>' . __('accounting::lang.reverse_entry') . '
                                    </a>
                                    </li>';
                        }

                        $html .= '</ul></div>';

                        return $html;
                    }
                )
                ->editColumn('amount', function ($row) {
                    return $this->util->num_f($row->amount, true);
                })
                ->editColumn('operation_date', function ($row) {
                    return $this->util->format_date($row->operation_date, true);
                })
                ->filterColumn('added_by', function ($query, $keyword) {
                    $query->whereRaw("CONCAT(COALESCE(u.surname, ''), ' ', 
                    COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) like ?", ["%{$keyword}%"]);
                })
                ->editColumn('ref_no', function ($row) {
                    return LedgerService::refWithState($row);
                })
                ->rawColumns(['action', 'ref_no'])
                ->make(true);
        }

        return view('accounting::transfer.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.add_transfer']);

        if (request()->ajax()) {
            return view('accounting::transfer.create');
        }
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function store(Request $request)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.add_transfer']);

        try {
            $data = $this->prepareTransfer($request, $business_id);
        } catch (\InvalidArgumentException $e) {
            return ['success' => 0, 'msg' => $e->getMessage()];
        }

        try {
            DB::beginTransaction();

            $user_id = request()->session()->get('user.id');
            $date = $data['date'];

            $accounting_settings = $this->accountingUtil->getAccountingSettings($business_id);

            $ref_no = $request->get('ref_no');
            if (empty($ref_no)) {
                $ref_count = $this->util->setAndGetReferenceCount('accounting_transfer');
                $prefix = !empty($accounting_settings['transfer_prefix']) ?
                    $accounting_settings['transfer_prefix'] : '';

                //Generate reference number
                $ref_no = $this->util->generateReferenceNumber('accounting_transfer', $ref_count, $business_id, $prefix);
            }

            $acc_trans_mapping = new AccountingAccTransMapping();
            $acc_trans_mapping->business_id = $business_id;
            $acc_trans_mapping->ref_no = $ref_no;
            $acc_trans_mapping->note = $request->get('note');
            $acc_trans_mapping->type = 'transfer';
            $acc_trans_mapping->created_by = $user_id;
            $acc_trans_mapping->operation_date = $date;
            $acc_trans_mapping->save();

            $from_transaction_data = [
                'acc_trans_mapping_id' => $acc_trans_mapping->id,
                'amount' => $data['amount'],
                // Money leaves the "from" account (credit) and enters the "to" account (debit)
                'type' => 'credit',
                'sub_type' => 'transfer',
                'accounting_account_id' => $data['from_account'],
                'created_by' => $user_id,
                'operation_date' => $date,
            ];

            $to_transaction_data = $from_transaction_data;
            $to_transaction_data['accounting_account_id'] = $data['to_account'];
            $to_transaction_data['type'] = 'debit';

            AccountingAccountsTransaction::create($from_transaction_data);
            AccountingAccountsTransaction::create($to_transaction_data);

            DB::commit();

            $output = [
                'success' => 1,
                'msg' => __('lang_v1.added_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

            $output = [
                'success' => 0,
                'msg' => \Modules\Accounting\Services\LedgerService::userMessage($e),
            ];
        }

        return $output;
    }

    /**
     * Show the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function show($id)
    {
        return view('accounting::show');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit($id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.edit_transfer']);

        if (request()->ajax()) {
            [$mapping_transaction, $from_transaction, $to_transaction] = $this->transferLines($business_id, $id);

            $account_names = AccountingAccount::where('business_id', $business_id)
                ->whereIn('id', [$from_transaction->accounting_account_id, $to_transaction->accounting_account_id])
                ->pluck('name', 'id')
                ->toArray();

            return view('accounting::transfer.edit')->with(compact(
                'mapping_transaction',
                'from_transaction',
                'to_transaction',
                'account_names'
            ));
        }
    }

    /**
     * Returns the transfer header with its "from" (credit) and "to" (debit) lines, scoped to the business.
     */
    private function transferLines($business_id, $id)
    {
        $mapping_transaction = AccountingAccTransMapping::where('id', $id)
            ->where('business_id', $business_id)
            ->where('type', 'transfer')
            ->firstOrFail();

        $from_transaction = AccountingAccountsTransaction::where('acc_trans_mapping_id', $id)
            ->where('type', 'credit')
            ->firstOrFail();
        $to_transaction = AccountingAccountsTransaction::where('acc_trans_mapping_id', $id)
            ->where('type', 'debit')
            ->firstOrFail();

        return [$mapping_transaction, $from_transaction, $to_transaction];
    }

    /**
     * Validates a transfer request and returns its normalized data.
     *
     * @throws \InvalidArgumentException
     */
    private function prepareTransfer(Request $request, $business_id)
    {
        $from_account = (int) $request->get('from_account');
        $to_account = (int) $request->get('to_account');
        $amount = (float) $this->util->num_uf($request->get('amount'));

        if (empty($from_account) || empty($to_account)) {
            throw new \InvalidArgumentException(__('accounting::lang.transfer_accounts_required'));
        }
        if ($from_account === $to_account) {
            throw new \InvalidArgumentException(__('accounting::lang.transfer_same_account'));
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException(__('accounting::lang.transfer_invalid_amount'));
        }
        $this->accountingUtil->assertPostableAccount($business_id, $from_account);
        $this->accountingUtil->assertPostableAccount($business_id, $to_account);

        try {
            $date = $this->util->uf_date($request->get('operation_date'), true);
        } catch (\Exception $e) {
            $date = null;
        }
        if (empty($date)) {
            throw new \InvalidArgumentException(__('accounting::lang.transfer_invalid_date'));
        }

        return compact('from_account', 'to_account', 'amount', 'date');
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  Request  $request
     * @param  int  $id
     * @return Response
     */
    public function update(Request $request, $id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.edit_transfer']);

        [$mapping_transaction, $from_transaction, $to_transaction] = $this->transferLines($business_id, $id);

        try {
            $data = $this->prepareTransfer($request, $business_id);
        } catch (\InvalidArgumentException $e) {
            return ['success' => 0, 'msg' => $e->getMessage()];
        }

        if ($mapping_transaction->isReversed() || $mapping_transaction->isReversal()) {
            return ['success' => 0, 'msg' => __('accounting::lang.reversed_entry_not_editable')];
        }

        try {
            DB::beginTransaction();
            $before = LedgerService::snapshot($mapping_transaction);
            $date = $data['date'];

            // Keep the existing reference when the field is left empty
            $ref_no = $request->get('ref_no');
            if (! empty($ref_no)) {
                $mapping_transaction->ref_no = $ref_no;
            }
            $mapping_transaction->note = $request->get('note');
            $mapping_transaction->operation_date = $date;
            $mapping_transaction->save();

            $from_transaction->accounting_account_id = $data['from_account'];
            $from_transaction->operation_date = $date;
            $from_transaction->amount = $data['amount'];
            $from_transaction->save();

            $to_transaction->accounting_account_id = $data['to_account'];
            $to_transaction->operation_date = $date;
            $to_transaction->amount = $data['amount'];
            $to_transaction->save();

            LedgerService::audit($business_id, 'updated', 'entry', $mapping_transaction->id, $mapping_transaction->ref_no,
                __('accounting::lang.audit_updated_desc', ['ref' => $mapping_transaction->ref_no]), $before, LedgerService::snapshot($mapping_transaction->fresh()));

            DB::commit();

            $output = [
                'success' => 1,
                'msg' => __('lang_v1.updated_success'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

            $output = [
                'success' => 0,
                'msg' => \Modules\Accounting\Services\LedgerService::userMessage($e),
            ];
        }

        return $output;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function destroy($id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.delete_transfer']);

        $user_id = request()->session()->get('user.id');

        $acc_trans_mapping = AccountingAccTransMapping::where('id', $id)
            ->where('business_id', $business_id)
            ->where('type', 'transfer')
            ->firstOrFail();

        // A posted transfer is never deleted: it is cancelled by a reversing entry
        return LedgerService::reverseResponse($acc_trans_mapping, request()->input('reason'));
    }
}