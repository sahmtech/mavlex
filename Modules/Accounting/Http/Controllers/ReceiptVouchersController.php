<?php

namespace Modules\Accounting\Http\Controllers;

use App\Contact;
use App\Events\TransactionPaymentAdded;
use App\Exceptions\AdvanceBalanceNotAvailable;
use App\Http\Controllers\Controller;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;
use Modules\Accounting\Services\LedgerService;
use Modules\Accounting\Services\VoucherService;
use Yajra\DataTables\Facades\DataTables;

class ReceiptVouchersController extends Controller
{
    use AuthorizesAccounting;

    protected $transactionUtil;

    protected $moduleUtil;

    public function __construct(TransactionUtil $transactionUtil, ModuleUtil $moduleUtil)
    {
        $this->transactionUtil = $transactionUtil;
        $this->moduleUtil = $moduleUtil;
    }

    protected function index()
    {
        $business_id = request()->session()->get('user.business_id');
        $this->authorizeAccounting(['accounting.receipt_vouchers']);

        $is_admin = $is_superadmin = false;
        $can_print_receipt_vouchers = $this->accountingAllowed(['accounting.print_receipt_vouchers']);

        $contacts = Contact::where('business_id', $business_id)->whereNot('id', 1)->where('type', 'customer')->get();
        $transactionUtil = new TransactionUtil();
        $moduleUtil = new ModuleUtil();
        $accounts = $moduleUtil->accountsDropdown($business_id, true, false, true);
        $payment_types = $transactionUtil->payment_types(null, true, $business_id);

        if (request()->ajax()) {
            // The voucher documents (own numbering), not every payment of the business
            return app(VoucherService::class)->dataTable($business_id, 'receipt', request(), $can_print_receipt_vouchers,
                $this->accountingAllowed(['accounting.cancel_receipt_vouchers']));
        }

        return view('accounting::receipt_vouchers.index', compact('payment_types', 'accounts', 'contacts'));
    }

    protected function store(Request $request)
    {
        $this->authorizeAccounting(['accounting.add_receipt_vouchers']);

        $transaction_id = $request->input('transaction_id');
        if ($transaction_id) {
            try {
                $business_id = $request->session()->get('user.business_id');
                $transaction = Transaction::where('business_id', $business_id)->with(['contact'])->findOrFail($transaction_id);

                $transaction_before = $transaction->replicate();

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

                    $prefix_type = 'purchase_payment';
                    if (in_array($transaction->type, ['sell', 'sell_return'])) {
                        $prefix_type = 'sell_payment';
                    } elseif (in_array($transaction->type, ['expense', 'expense_refund'])) {
                        $prefix_type = 'expense_payment';
                    }

                    DB::beginTransaction();

                    // The payment reference is the voucher number (own receipt voucher numbering)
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
                        $voucher_no = app(VoucherService::class)->registerPayment('receipt', $tp, $transaction->contact_id)->voucher_no;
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

            try {
                DB::beginTransaction();

                $business_id = request()->session()->get('business.id');
                LedgerService::assertOpen($business_id, $this->transactionUtil->uf_date($request->input('paid_on'), true));
                $tp = $this->transactionUtil->payContact($request);
                $voucher_no = app(VoucherService::class)->registerPayment('receipt', $tp, $request->input('contact_id'))->voucher_no;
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
                \Log::emergency('File:' . $e->getFile() . 'Line:' . $e->getLine() . 'Message:' . $e->getMessage());

                $output = [
                    'success' => false,
                    'msg' => \Modules\Accounting\Services\LedgerService::userMessage($e),
                ];
            }

            return redirect()->back()->with(['status' => $output]);
        }
    }

    protected function loadNeededData(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');

        $this->authorizeAccounting(['accounting.add_receipt_vouchers', 'accounting.receipt_vouchers']);

        if ($request->contact_id) {
            $contact = Contact::where('business_id', $business_id)->where('id', $request->contact_id)->first();
            if ($contact) {
                $trans = Transaction::where('business_id', $business_id)
                    ->where('contact_id', $contact->id)
                    ->where('status', 'final')
                    ->whereIn('payment_status', ['due', 'partial'])
                    ->get()
                    ->toArray();
                return response()->json(['success' => true, 'trans' => $trans], 200);
            }
        }
        if ($request->transaction_id) {
            $transaction = Transaction::where('business_id', $business_id)->where('type', 'sell')->where('id', $request->transaction_id)->first();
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
