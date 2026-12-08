<?php

namespace Modules\Accounting\Http\Controllers;

use App\Account;
use App\AccountTransaction;
use App\Contact;
use App\Events\TransactionPaymentAdded;
use App\Exceptions\AdvanceBalanceNotAvailable;
use App\Http\Controllers\Controller;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;
use Modules\Accounting\Services\LedgerService;
use Modules\Accounting\Services\VoucherService;
use Modules\Accounting\Utils\AccountingUtil;
use Yajra\DataTables\Facades\DataTables;

class PaymentVouchersController extends Controller
{
    use AuthorizesAccounting;

    protected $transactionUtil;

    protected $moduleUtil;

    protected $commonUtil;

    protected $accountingUtil;

    public function __construct(TransactionUtil $transactionUtil, ModuleUtil $moduleUtil, Util $commonUtil, AccountingUtil $accountingUtil)
    {
        $this->transactionUtil = $transactionUtil;
        $this->moduleUtil = $moduleUtil;
        $this->commonUtil = $commonUtil;
        $this->accountingUtil = $accountingUtil;
    }
    protected function index()
    {
        $business_id = request()->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.payment_vouchers']);

        $is_admin = $is_superadmin = false;
        $can_print_payment_vouchers = $this->accountingAllowed(['accounting.print_payment_vouchers']);

        $contacts = Contact::where('business_id', $business_id)->whereNot('id', 1)->where('type', 'supplier')->get();
        $transactionUtil = new TransactionUtil();

        // Beneficiary accounts (debit side): any postable account of this business
        $accounts = $this->postableAccounts($business_id);
        // Paying accounts (credit side): postable asset accounts (cash, banks...)
        $from_accounts = $this->postableAccounts($business_id, ['asset']);
        $payment_types = $transactionUtil->payment_types(null, true, $business_id);

        if (request()->ajax()) {
            // The voucher documents (own numbering), not every payment of the business
            return app(VoucherService::class)->dataTable($business_id, 'payment', request(), $can_print_payment_vouchers,
                $this->accountingAllowed(['accounting.cancel_payment_vouchers']));
        }

        return view('accounting::payment_vouchers.index', compact('payment_types', 'accounts', 'from_accounts', 'contacts'));
    }

    /**
     * Leaf (postable) accounts of the business for dropdowns.
     */
    private function postableAccounts($business_id, $primary_types = null)
    {
        return AccountingAccount::where('business_id', $business_id)
            ->where('status', 'active')
            ->when(! empty($primary_types), function ($q) use ($primary_types) {
                $q->whereIn('account_primary_type', $primary_types);
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('accounting_accounts as children')
                    ->whereColumn('children.parent_account_id', 'accounting_accounts.id');
            })
            ->orderBy('gl_code')
            ->get(['id', 'name', 'gl_code', 'status'])
            ->map(function ($a) {
                return ['id' => $a->id, 'name' => $a->name.' ('.$a->gl_code.')', 'status' => $a->status];
            })
            ->toArray();
    }

    protected function store(Request $request)
    {
        $this->authorizeAccounting(['accounting.add_payment_vouchers']);

        $transaction_id = $request->input('transaction_id');
        if ($transaction_id) {
            try {
                $business_id = $request->session()->get('user.business_id');
                $transaction = Transaction::where('business_id', $business_id)->with(['contact'])->findOrFail($transaction_id);

                $transaction_before = $transaction->replicate();

                if (!(auth()->user()->can('purchase.payments') || auth()->user()->can('sell.payments') || auth()->user()->can('all_expense.access') || auth()->user()->can('view_own_expense'))) {
                    //temp  abort(403, 'Unauthorized action.');
                }

                if ($transaction->payment_status != 'paid') {
                    $inputs = $request->only(['amount', 'method', 'note']);
                    $inputs['paid_on'] = $this->transactionUtil->uf_date($request->input('paid_on'), true);
                    $inputs['transaction_id'] = $transaction->id;
                    $inputs['amount'] = $this->transactionUtil->num_uf($inputs['amount']);
                    $inputs['created_by'] = auth()->user()->id;
                    $inputs['payment_for'] = $transaction->contact_id;

                    if ($inputs['method'] == 'custom_pay_1') {
                        $inputs['transaction_no'] = $request->input('transaction_no_1');
                    } elseif ($inputs['method'] == 'custom_pay_2') {
                        $inputs['transaction_no'] = $request->input('transaction_no_2');
                    } elseif ($inputs['method'] == 'custom_pay_3') {
                        $inputs['transaction_no'] = $request->input('transaction_no_3');
                    }

                    if (!empty($request->input('account_id')) && $inputs['method'] != 'advance') {
                        $inputs['account_id'] = $request->input('account_id');
                    }

                    $prefix_type = 'purchase_payment';
                    if (in_array($transaction->type, ['sell', 'sell_return'])) {
                        $prefix_type = 'sell_payment';
                    } elseif (in_array($transaction->type, ['expense', 'expense_refund'])) {
                        $prefix_type = 'expense_payment';
                    }

                    DB::beginTransaction();
                    
                    // The payment reference is the voucher number (own payment voucher numbering)
                    LedgerService::assertOpen($business_id, $inputs['paid_on']);

                    $inputs['business_id'] = $request->session()->get('business.id');
                    $inputs['document'] = $this->transactionUtil->uploadFile($request, 'document', 'documents');

                    //Pay from advance balance
                    $payment_amount = $inputs['amount'];
                    $contact_balance = !empty($transaction->contact) ? $transaction->contact->balance : 0;
                    if ($inputs['method'] == 'advance' && $inputs['amount'] > $contact_balance) {
                        throw new AdvanceBalanceNotAvailable(__('lang_v1.required_advance_balance_not_available'));
                    }

                    if (!empty($inputs['amount'])) {
                        $tp = TransactionPayment::create($inputs);
                        $voucher_no = app(VoucherService::class)->registerPayment('payment', $tp, $transaction->contact_id)->voucher_no;

                        if (!empty($request->input('denominations'))) {
                            $this->transactionUtil->addCashDenominations($tp, $request->input('denominations'));
                        }

                        $inputs['transaction_type'] = $transaction->type;
                        event(new TransactionPaymentAdded($tp, $inputs));
                    }

                    //update payment status
                    $payment_status = $this->transactionUtil->updatePaymentStatus($transaction_id, $transaction->final_total);
                    $transaction->payment_status = $payment_status;

                    $this->transactionUtil->activityLog($transaction, 'payment_edited', $transaction_before);

                    DB::commit();
                }

                $output = [
                    'success' => true,
                    'msg' => ! empty($voucher_no) ? __('accounting::lang.voucher_saved', ['no' => $voucher_no]) : __('purchase.payment_added_success'),
                ];
            } catch (\Exception $e) {
                DB::rollBack();
                $msg = __('messages.something_went_wrong');

                if (get_class($e) == \App\Exceptions\AdvanceBalanceNotAvailable::class || $e instanceof \Modules\Accounting\Exceptions\PeriodLockedException) {
                    $msg = $e->getMessage();
                } else {
                    Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());
                }

                $output = [
                    'success' => false,
                    'msg' => $msg,
                ];
            }
            return redirect()->back()->with(['status' => $output]);
        } else {
            if (!$request->account_id) {
                if (!(auth()->user()->can('sell.payments') || auth()->user()->can('purchase.payments'))) {
                    //temp  abort(403, 'Unauthorized action.');
                }

                try {
                    DB::beginTransaction();

                    $business_id = request()->session()->get('business.id');
                    LedgerService::assertOpen($business_id, $this->transactionUtil->uf_date($request->input('paid_on'), true));
                    $tp = $this->transactionUtil->payContact($request);
                    $voucher_no = app(VoucherService::class)->registerPayment('payment', $tp, $request->input('contact_id'))->voucher_no;
                    $pos_settings = !empty(session()->get('business.pos_settings')) ? json_decode(session()->get('business.pos_settings'), true) : [];
                    $enable_cash_denomination_for_payment_methods = !empty($pos_settings['enable_cash_denomination_for_payment_methods']) ? $pos_settings['enable_cash_denomination_for_payment_methods'] : [];
                    //add cash denomination
                    if (in_array($tp->method, $enable_cash_denomination_for_payment_methods) && !empty($request->input('denominations')) && !empty($pos_settings['enable_cash_denomination_on']) && $pos_settings['enable_cash_denomination_on'] == 'all_screens') {
                        $denominations = [];

                        foreach ($request->input('denominations') as $key => $value) {
                            if (!empty($value)) {
                                $denominations[] = [
                                    'business_id' => $business_id,
                                    'amount' => $key,
                                    'total_count' => $value,
                                ];
                            }
                        }

                        if (!empty($denominations)) {
                            $tp->denominations()->createMany($denominations);
                        }
                    }

                    DB::commit();
                    $output = [
                        'success' => true,
                        'msg' => __('accounting::lang.voucher_saved', ['no' => $voucher_no]),
                    ];
                } catch (\Exception $e) {
                    DB::rollBack();
                    Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

                    $output = [
                        'success' => false,
                        'msg' => \Modules\Accounting\Services\LedgerService::userMessage($e),
                    ];
                }

                return redirect()->back()->with(['status' => $output]);
            } else {
                // Payment to an account: the beneficiary account is debited and the paying
                // (cash / bank) account is credited, as one balanced voucher document.
                try {
                    $business_id = session()->get('user.business_id');
                    $user_id = session()->get('user.id');

                    $amount = (float) $this->commonUtil->num_uf($request->input('amount'));
                    $account_id = (int) $request->input('account_id');
                    $from_account = (int) $request->input('from_account');

                    if (empty($from_account)) {
                        throw new \InvalidArgumentException(__('accounting::lang.voucher_from_account_required'));
                    }
                    if ($account_id === $from_account) {
                        throw new \InvalidArgumentException(__('accounting::lang.transfer_same_account'));
                    }
                    if ($amount <= 0) {
                        throw new \InvalidArgumentException(__('accounting::lang.transfer_invalid_amount'));
                    }
                    $this->accountingUtil->assertPostableAccount($business_id, $account_id);
                    $this->accountingUtil->assertPostableAccount($business_id, $from_account);

                    $operation_date = $this->commonUtil->uf_date($request->input('paid_on'), true);
                    if (empty($operation_date)) {
                        throw new \InvalidArgumentException(__('accounting::lang.transfer_invalid_date'));
                    }

                    DB::beginTransaction();

                    $mapping = new AccountingAccTransMapping();
                    $mapping->business_id = $business_id;
                    $mapping->ref_no = app(VoucherService::class)->nextNumber($business_id, 'payment');
                    $mapping->type = 'payment_voucher';
                    $mapping->note = $request->input('note');
                    $mapping->created_by = $user_id;
                    $mapping->operation_date = $operation_date;
                    $mapping->save();

                    $line = [
                        'acc_trans_mapping_id' => $mapping->id,
                        'amount' => $amount,
                        'sub_type' => 'payment_voucher',
                        'operation_date' => $operation_date,
                        'created_by' => $user_id,
                        'note' => $request->input('note'),
                    ];
                    AccountingAccountsTransaction::create($line + ['accounting_account_id' => $account_id, 'type' => 'debit']);
                    AccountingAccountsTransaction::create($line + ['accounting_account_id' => $from_account, 'type' => 'credit']);
                    app(VoucherService::class)->registerMapping('payment', $mapping, $account_id, $from_account, $amount);

                    DB::commit();

                    $output = [
                        'success' => true,
                        'msg' => __('accounting::lang.payment_voucher_saved', ['ref' => $mapping->ref_no]),
                    ];
                } catch (\InvalidArgumentException $e) {
                    DB::rollBack();
                    $output = [
                        'success' => false,
                        'msg' => $e->getMessage(),
                    ];
                } catch (\Exception $e) {
                    DB::rollBack();
                    Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

                    $output = [
                        'success' => false,
                        'msg' => \Modules\Accounting\Services\LedgerService::userMessage($e),
                    ];
                }

                return redirect()->back()->with(['status' => $output]);
            }
        }
    }

    protected function loadNeededData(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.add_payment_vouchers', 'accounting.payment_vouchers']);

        if ($request->contact_id) {
            $contact = Contact::where('business_id', $business_id)->where('id', $request->contact_id)->first();
            if ($contact) {
                $trans = Transaction::where('business_id', $business_id)
                    ->where('contact_id', $contact->id)
                    ->whereIn('payment_status', ['due', 'partial'])
                    ->get(['id', 'type', 'ref_no', 'invoice_no', 'final_total', 'payment_status'])
                    ->toArray();

                return response()->json(['success' => true, 'trans' => $trans], 200);
            }
        }
        if ($request->transaction_id) {
            $transaction = Transaction::where('business_id', $business_id)->where('id', $request->transaction_id)->first();
            if ($transaction) {
                $transactionUtil = new TransactionUtil();
                $paid_amount = $transactionUtil->getTotalPaid($request->transaction_id);
                $amount = $transaction->final_total - $paid_amount;
                if ($amount < 0) {
                    $amount = 0;
                }
                return response()->json(['success' => true, 'amount' => $amount], 200);
            }
        }
        return response()->json([
            'success' => false,
            'msg' => __("messages.something_went_wrong")
        ]);
    }
}