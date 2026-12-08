<?php

namespace Modules\Accounting\Http\Controllers;

use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;

use App\Contact;
use App\User;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\AccountingAccountsTransactionHistory;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Entities\AccountingAccTransMappingHistory;
use Modules\Accounting\Entities\CostCenter;
use Modules\Accounting\Services\LedgerService;
use Modules\Accounting\Utils\AccountingUtil;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Facades\Auth;

class JournalEntryController extends Controller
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


        $this->authorizeAccounting(['accounting.journals']);

        $is_superadmin = auth()->user()->can('superadmin');
        $is_admin = auth()->user()->can('Admin#' . request()->session()->get('user.business_id'));
        $can_delete_journals = auth()->user()->can('accounting.delete_journal');
        $can_edit_journals = auth()->user()->can('accounting.edit_journal');
        if (request()->ajax()) {
            $journal = AccountingAccTransMapping::where('accounting_acc_trans_mappings.business_id', $business_id)
                ->join('users as u', 'accounting_acc_trans_mappings.created_by', 'u.id')
                ->where('type', 'journal_entry')
                ->select([
                    'accounting_acc_trans_mappings.id',
                    'ref_no',
                    'operation_date',
                    'note',
                    'path_file',
                    'reversed_by_id',
                    'reversal_of_id',
                    DB::raw("CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,'')) as added_by"),
                ]);

            if (!empty(request()->start_date) && !empty(request()->end_date)) {
                $start = request()->start_date;
                $end = request()->end_date;
                $journal->whereDate('accounting_acc_trans_mappings.operation_date', '>=', $start)
                    ->whereDate('accounting_acc_trans_mappings.operation_date', '<=', $end);
            }

            return Datatables::of($journal)
                ->addColumn(
                    'action',
                    function ($row) use ($can_delete_journals, $can_edit_journals, $is_admin, $is_superadmin) {
                        $html = '<div class="btn-group">
                                <button type="button" class="btn btn-info dropdown-toggle btn-xs" 
                                    data-toggle="dropdown" aria-expanded="false">' .
                            __('messages.actions') .
                            '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                                    </span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-left" role="menu">';

                        $locked = ! empty($row->reversed_by_id) || ! empty($row->reversal_of_id);
                        if (($is_admin || $can_edit_journals || $is_superadmin) && ! $locked) {
                            $html .= '<li>
                                    <a href="' . action([\Modules\Accounting\Http\Controllers\JournalEntryController::class, 'edit'], [$row->id]) . '">
                                        <i class="fas fa-edit"></i>' . __('messages.edit') . '
                                    </a>
                                </li>';
                        }
                      
                            $html .= '<li>
                                    <a href="' . action('\Modules\Accounting\Http\Controllers\JournalEntryController@history_index', [$row->id]) . '">
                                        <i class="fas fa-history" aria-hidden="true"></i>' . __("accounting::lang.history_edit") . '
                                    </a>
                                </li><li>
                                    <a class=" btn-modal" 
                                  data-container="#printJournalEntry"
                                     data-href="' . action('\Modules\Accounting\Http\Controllers\JournalEntryController@print', [$row->id]) . '">
                                        <i class="fa fa-print" aria-hidden="true"></i>' . __("messages.print") . '
                                    </a>
                                </li>';
                     
                        
                        if (($is_admin || $can_delete_journals || $is_superadmin) && ! $locked) {
                            $html .= '<li>
                                    <a href="#" data-href="' . action([\Modules\Accounting\Http\Controllers\JournalEntryController::class, 'destroy'], [$row->id]) . '" class="delete_journal_button">
                                        <i class="fas fa-undo" aria-hidden="true"></i>' . __('accounting::lang.reverse_entry') . '
                                    </a>
                                    </li>';
                        }

                        $html .= '</ul></div>';

                        return $html;
                    }
                )
                ->addColumn('path_file', function ($row) {
                    $html = '';
                    if (!empty($row->path_file)) {
                        $html .= '<button class="btn btn-xs btn-info "  onclick="window.location.href = \'/uploads/' . $row->path_file . '\'"><i class="fa fa-eye"></i> ' . __('accounting::lang.attachment_view') . '</button>';
                        '&nbsp;';
                    } else {
                        $html .= '<span class="text-warning">' . __('accounting::lang.no_attachment_to_show') . '</span>';
                    }
                    return $html;
                })
                ->editColumn('ref_no', function ($row) {
                    return LedgerService::refWithState($row);
                })
                ->rawColumns(['action', 'path_file', 'ref_no'])
                ->make(true);
        }

        return view('accounting::journal_entry.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.add_journal']);

        $allCenters = CostCenter::where('business_id', $business_id)->get();

        return view('accounting::journal_entry.create', compact('allCenters'));
    }

    /**
     * Validates and normalises the posted journal lines.
     *
     * @return array{ok: bool, msg: ?string, lines: array}
     */
    private function prepareJournalLines(Request $request, $business_id)
    {
        $account_ids = (array) $request->get('account_id', []);
        $debits = (array) $request->get('debit', []);
        $credits = (array) $request->get('credit', []);
        $cost_centers = (array) $request->get('cost_center', []);
        $additional_notes = (array) $request->get('additional_notes', []);
        $line_ids = (array) $request->get('accounts_transactions_id', []);

        $parse = function ($value) {
            if ($value === null || $value === '') {
                return 0.0;
            }

            return (float) $this->util->num_uf($value);
        };

        $result = \Modules\Accounting\Utils\JournalEntryValidator::validateJournalLines($account_ids, $debits, $credits, $parse);
        if (! $result['ok']) {
            return ['ok' => false, 'msg' => __('accounting::lang.journal_error_'.$result['error'], [
                'debit' => $this->util->num_f($result['total_debit']),
                'credit' => $this->util->num_f($result['total_credit']),
            ]), 'lines' => []];
        }

        $posted_ids = array_values(array_filter($account_ids, fn ($id) => $id !== '' && $id !== null));
        if (count($posted_ids) < 2) {
            return ['ok' => false, 'msg' => __('accounting::lang.journal_error_min_lines'), 'lines' => []];
        }

        if (! \Modules\Accounting\Utils\JournalEntryValidator::accountsBelongToBusiness($posted_ids, (int) $business_id)) {
            return ['ok' => false, 'msg' => __('accounting::lang.account_not_found_in_business'), 'lines' => []];
        }

        if (AccountingAccount::whereIn('id', $posted_ids)->whereHas('child_accounts')->exists()) {
            return ['ok' => false, 'msg' => __('accounting::lang.parent_account_not_postable'), 'lines' => []];
        }

        $center_ids = array_values(array_unique(array_filter($cost_centers, fn ($id) => $id !== '' && $id !== null)));
        if (! empty($center_ids)
            && CostCenter::where('business_id', $business_id)->whereIn('id', $center_ids)->count() !== count($center_ids)) {
            return ['ok' => false, 'msg' => __('accounting::lang.cost_center_not_found_in_business'), 'lines' => []];
        }

        $lines = [];
        foreach ($account_ids as $index => $account_id) {
            if ($account_id === '' || $account_id === null) {
                continue;
            }
            $debit = $parse($debits[$index] ?? null);
            $credit = $parse($credits[$index] ?? null);
            $lines[] = [
                'existing_id' => ! empty($line_ids[$index]) ? (int) $line_ids[$index] : null,
                'accounting_account_id' => $account_id,
                'type' => $debit > 0 ? 'debit' : 'credit',
                'amount' => $debit > 0 ? $debit : $credit,
                'cost_center_id' => ! empty($cost_centers[$index]) ? $cost_centers[$index] : null,
                'additional_notes' => $additional_notes[$index] ?? '',
            ];
        }

        return ['ok' => true, 'msg' => null, 'lines' => $lines];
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
        $this->authorizeAccounting(['accounting.add_journal']);

        $prepared = $this->prepareJournalLines($request, $business_id);
        if (! $prepared['ok']) {
            return redirect()->back()->withInput()->with('status', ['success' => 0, 'msg' => $prepared['msg']]);
        }

        try {
            DB::beginTransaction();

            $user_id = request()->session()->get('user.id');
            $journal_date = $request->get('journal_date');

            $accounting_settings = $this->accountingUtil->getAccountingSettings($business_id);

            $ref_no = $request->get('ref_no');
            $ref_count = $this->util->setAndGetReferenceCount('journal_entry');
            if (empty($ref_no)) {
                $prefix = !empty($accounting_settings['journal_entry_prefix']) ?
                    $accounting_settings['journal_entry_prefix'] : '';

                //Generate reference number
                $ref_no = $this->util->generateReferenceNumber('journal_entry', $ref_count, $business_id, $prefix);
            }

            $acc_trans_mapping = new AccountingAccTransMapping();
            if ($request->hasFile('attachment')) {
                $attachment = $request->file('attachment');
                $attachment_name = $attachment->store('/journal_entry');
                $acc_trans_mapping->path_file = $attachment_name;
            }
            $acc_trans_mapping->business_id = $business_id;
            $acc_trans_mapping->ref_no = $ref_no;
            $acc_trans_mapping->note = $request->get('note');
            $acc_trans_mapping->type = 'journal_entry';
            $acc_trans_mapping->created_by = $user_id;
            $acc_trans_mapping->operation_date = $this->util->uf_date($journal_date, true);
            $acc_trans_mapping->save();

            //save details in account trnsactions table
            foreach ($prepared['lines'] as $line) {
                unset($line['existing_id']);
                $line['created_by'] = $user_id;
                $line['operation_date'] = $acc_trans_mapping->operation_date;
                $line['sub_type'] = 'journal_entry';
                $line['acc_trans_mapping_id'] = $acc_trans_mapping->id;

                $accounts_transactions = new AccountingAccountsTransaction();
                $accounts_transactions->fill($line);
                $accounts_transactions->save();
            }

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

        return redirect()->route('journal-entry.index')->with('status', $output);
    }

    /**
     * Show the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function show($id)
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.view_journal']);

        return view('accounting::journal_entry.show');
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

        $this->authorizeAccounting(['accounting.edit_journal']);

        $journal = AccountingAccTransMapping::where('business_id', $business_id)
            ->where('type', 'journal_entry')
            ->where('id', $id)
            ->firstOrFail();
        if ($journal->isReversed() || $journal->isReversal()) {
            return redirect()->route('journal-entry.index')->with('status', ['success' => 0, 'msg' => __('accounting::lang.reversed_entry_not_editable')]);
        }
        $accounts_transactions = AccountingAccountsTransaction::with('account')
            ->where('acc_trans_mapping_id', $id)
            ->get()->toArray();
        $allCenters = CostCenter::where('business_id', $business_id)->get();

        return view('accounting::journal_entry.edit')
            ->with(compact('journal', 'accounts_transactions', 'allCenters'));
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
        $this->authorizeAccounting(['accounting.edit_journal']);

        $acc_trans_mapping = AccountingAccTransMapping::where('business_id', $business_id)
            ->where('type', 'journal_entry')
            ->where('id', $id)
            ->firstOrFail();
        if ($acc_trans_mapping->isReversed() || $acc_trans_mapping->isReversal()) {
            return redirect()->route('journal-entry.index')->with('status', ['success' => 0, 'msg' => __('accounting::lang.reversed_entry_not_editable')]);
        }

        $prepared = $this->prepareJournalLines($request, $business_id);
        if (! $prepared['ok']) {
            return redirect()->back()->withInput()->with('status', ['success' => 0, 'msg' => $prepared['msg']]);
        }

        try {
            DB::beginTransaction();

            $before = LedgerService::snapshot($acc_trans_mapping);
            $user_id = request()->session()->get('user.id');
            $journal_date = $request->get('journal_date');

            $accountingAccTransMappingHistory = AccountingAccTransMappingHistory::create([
                'accounting_accounts_transactions_history_id' => $id,
                "business_id" => $acc_trans_mapping->business_id,
                "ref_no" => $acc_trans_mapping->ref_no,
                "type" => $acc_trans_mapping->type,
                "created_by" => Auth::user()->id,
                "operation_date" => $acc_trans_mapping->operation_date,
                "note" => $acc_trans_mapping->note,
                'path_file' => $acc_trans_mapping->path_file,
            ]);
            if ($request->hasFile('attachment')) {
                $attachment = $request->file('attachment');
                $attachment_name = $attachment->store('/journal_entry');
                $acc_trans_mapping->path_file = $attachment_name;
            }
            $acc_trans_mapping->note = $request->get('note');
            $acc_trans_mapping->operation_date = $this->util->uf_date($journal_date, true);
            $acc_trans_mapping->update();

            // Existing lines of this journal only (never lines of another journal/business)
            $existing_lines = AccountingAccountsTransaction::where('acc_trans_mapping_id', $acc_trans_mapping->id)
                ->get()->keyBy('id');

            $saveHistory = function ($row) use ($accountingAccTransMappingHistory) {
                AccountingAccountsTransactionHistory::create([
                    'acc_trans_mapping_history_id' => $accountingAccTransMappingHistory->id,
                    'accounting_account_id' => $row->accounting_account_id,
                    'acc_trans_mapping_id' => $row->acc_trans_mapping_id,
                    'transaction_id' => $row->transaction_id,
                    'transaction_payment_id' => $row->transaction_payment_id,
                    'amount' => $row->amount,
                    'type' => $row->type,
                    'sub_type' => $row->sub_type,
                    'map_type' => $row->map_type,
                    'created_by' => Auth::user()->id,
                    'operation_date' => $row->operation_date,
                    'note' => $row->note,
                    'additional_notes' => $row->additional_notes,
                    'cost_center_id' => $row->cost_center_id,
                ]);
            };

            $kept_ids = [];
            foreach ($prepared['lines'] as $line) {
                $existing_id = $line['existing_id'];
                unset($line['existing_id']);
                $line['created_by'] = $user_id;
                $line['operation_date'] = $acc_trans_mapping->operation_date;
                $line['sub_type'] = 'journal_entry';
                $line['acc_trans_mapping_id'] = $acc_trans_mapping->id;

                if (! empty($existing_id) && $existing_lines->has($existing_id)) {
                    $row = $existing_lines->get($existing_id);
                    $saveHistory($row);
                    $row->fill($line);
                    $row->save();
                    $kept_ids[] = $existing_id;
                } else {
                    $row = new AccountingAccountsTransaction();
                    $row->fill($line);
                    $row->save();
                    $kept_ids[] = $row->id;
                }
            }

            // Lines removed in the form: keep them in history, then delete
            foreach ($existing_lines as $line_id => $row) {
                if (! in_array($line_id, $kept_ids)) {
                    $saveHistory($row);
                    $row->delete();
                }
            }

            LedgerService::audit($business_id, 'updated', 'entry', $acc_trans_mapping->id, $acc_trans_mapping->ref_no,
                __('accounting::lang.audit_updated_desc', ['ref' => $acc_trans_mapping->ref_no]), $before, LedgerService::snapshot($acc_trans_mapping->fresh()));

            $output = [
                'success' => 1,
                'msg' => __('lang_v1.updated_success'),
            ];

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

            $output = [
                'success' => 0,
                'msg' => \Modules\Accounting\Services\LedgerService::userMessage($e),
            ];
        }

        return redirect()->route('journal-entry.index')->with('status', $output);
    }

    public function history_index($id)
    {
        $business_id = request()->session()->get('user.business_id');
        $this->authorizeAccounting(['accounting.view_journal', 'accounting.journals']);
       
        if (request()->ajax()) {

            $journal = AccountingAccTransMappingHistory::where('accounting_accounts_transactions_history_id', $id)
                ->where('accounting_acc_trans_mapping_histories.business_id', $business_id)
                ->join('users as u', 'accounting_acc_trans_mapping_histories.created_by', 'u.id')
                ->where('type', 'journal_entry')
                ->select([
                    'accounting_acc_trans_mapping_histories.id', 'ref_no', 'operation_date', 'note', 'accounting_acc_trans_mapping_histories.path_file', 'accounting_acc_trans_mapping_histories.created_at',
                    DB::raw("CONCAT(COALESCE(u.surname, ''),' ',COALESCE(u.first_name, ''),' ',COALESCE(u.last_name,'')) as added_by"),
                ]);

            return Datatables::of($journal)
                ->addColumn(
                    'action',
                    function ($row) {
                        $html = '<div class="btn-group">
                                <button type="button" class="btn btn-info dropdown-toggle btn-xs" 
                                    data-toggle="dropdown" aria-expanded="false">' .
                            __("messages.actions") .
                            '<span class="caret"></span><span class="sr-only">Toggle Dropdown
                                    </span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-left" role="menu">';
                       
                            $html .= '<li>
                                <a href="' . action('\Modules\Accounting\Http\Controllers\JournalEntryController@history_view', [$row->id]) . '"
                                 data-href="' . action('\Modules\Accounting\Http\Controllers\JournalEntryController@history_view', [$row->id]) . '">
                                        <i class="fas fa-history" aria-hidden="true"></i>' . __("accounting::lang.history_edit") . '
                                   </a>
                                </li>';
                       



                        $html .= '</ul></div>';

                        return $html;
                    }
                )
                ->addColumn('path_file', function ($row) {
                    $html = '';
                    if (!empty($row->path_file)) {
                        $html .= '<button class="btn btn-xs btn-info "  onclick="window.location.href = \'/uploads/' . $row->path_file . '\'"><i class="fa fa-eye"></i> ' . __('accounting::lang.attachment_view') . '</button>';
                        '&nbsp;';
                    } else {
                        $html .= '<span class="text-warning">' . __('accounting::lang.no_attachment_to_show') . '</span>';
                    }
                    return $html;
                })
                ->rawColumns(['action', 'path_file'])
                ->make(true);
        }

        return view('accounting::journal_entry.history_index');
    }

    public function history_view($id)
    {
        $business_id = request()->session()->get('user.business_id');
        $this->authorizeAccounting(['accounting.view_journal', 'accounting.journals']);
       

        $journal = AccountingAccTransMappingHistory::where('business_id', $business_id)
            ->where('type', 'journal_entry')
            ->where('id', $id)
            ->firstOrFail();
        $accounts_transactions = AccountingAccountsTransactionHistory::with('account')
            ->where('acc_trans_mapping_history_id', $id)
            ->get()->toArray();


        $allCenters = CostCenter::where('business_id', $business_id)->get();

        return view('accounting::journal_entry.history_view')
            ->with(compact('journal', 'accounts_transactions', 'allCenters'));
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
        $this->authorizeAccounting(['accounting.delete_journal']);

        $user_id = request()->session()->get('user.id');

        // Only journal entries can be deleted here (not transfers, opening balances, ...)
        $acc_trans_mapping = AccountingAccTransMapping::where('id', $id)
            ->where('business_id', $business_id)
            ->where('type', 'journal_entry')
            ->firstOrFail();

        // A posted entry is never deleted: it is cancelled by a reversing entry
        return LedgerService::reverseResponse($acc_trans_mapping, request()->input('reason'));
    }

    public function print($id)
    {
        $business_id = request()->session()->get('user.business_id');
        $this->authorizeAccounting(['accounting.view_journal', 'accounting.journals']);
      
        $journal = AccountingAccTransMapping::where('business_id', $business_id)
            ->where('type', 'journal_entry')
            ->where('id', $id)
            ->firstOrFail();

          $journal_history = AccountingAccTransMappingHistory::where('accounting_accounts_transactions_history_id', $id)
            ->latest('created_at')
            ->first();
        if ($journal_history) {
            $journal['latest_update'] = $journal_history->creator->first_name . ' ' . $journal_history->creator->last_name;
            $journal['latest_update_at'] = $journal_history->created_at;
        } else {
            $journal['latest_update'] = ' - ';
            $journal['latest_update_at'] =null;
        }
        $accounts_transactions = AccountingAccountsTransaction::with('account')
            ->where('acc_trans_mapping_id', $journal->id)
            ->get();

        return view('accounting::journal_entry.print', compact('journal', 'accounts_transactions'));
    }
}