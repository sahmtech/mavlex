<?php

namespace Modules\Accounting\Http\Controllers;

use App\Business;
use App\Utils\TransactionUtil;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Entities\AccountingVoucher;
use Modules\Accounting\Http\Controllers\Concerns\AuthorizesAccounting;
use Modules\Accounting\Services\LedgerService;
use Modules\Accounting\Services\VoucherService;

/**
 * Printing and cancelling receipt / payment vouchers.
 */
class VoucherController extends Controller
{
    use AuthorizesAccounting;

    public function __construct(protected VoucherService $vouchers)
    {
    }

    public function print($id)
    {
        $business_id = $this->accountingBusinessId();
        $voucher = AccountingVoucher::with(['contact', 'transaction', 'account', 'cashAccount', 'creator', 'canceller'])
            ->where('business_id', $business_id)->findOrFail($id);
        $this->authorizeAccounting($voucher->voucher_type == AccountingVoucher::TYPE_RECEIPT
            ? ['accounting.print_receipt_vouchers', 'accounting.receipt_vouchers']
            : ['accounting.print_payment_vouchers', 'accounting.payment_vouchers']);

        // The accounting entry of the voucher (own entry, or the automatic entry of its payment)
        $mapping = ! empty($voucher->acc_trans_mapping_id)
            ? AccountingAccTransMapping::find($voucher->acc_trans_mapping_id)
            : AccountingAccTransMapping::where('business_id', $business_id)
                ->where(function ($q) use ($voucher) {
                    $q->where('transaction_payment_id', $voucher->transaction_payment_id)
                        ->orWhere(function ($q) use ($voucher) {
                            $q->where('ref_no', $voucher->voucher_no)->where('type', 'auto_payment');
                        });
                })
                ->whereNull('reversal_of_id')
                ->orderBy('id')->first();
        $lines = $mapping
            ? AccountingAccountsTransaction::with('account')->where('acc_trans_mapping_id', $mapping->id)->orderBy('type', 'desc')->get()
            : collect();

        $business = Business::find($business_id);
        $methods = app(TransactionUtil::class)->payment_types(null, true, $business_id);

        return view('accounting::vouchers.print', compact('voucher', 'mapping', 'lines', 'business', 'methods'));
    }

    public function cancel(Request $request, $id)
    {
        $business_id = $this->accountingBusinessId();
        $voucher = AccountingVoucher::where('business_id', $business_id)->findOrFail($id);
        $this->authorizeAccounting($voucher->voucher_type == AccountingVoucher::TYPE_RECEIPT
            ? ['accounting.cancel_receipt_vouchers']
            : ['accounting.cancel_payment_vouchers']);

        $reason = trim((string) $request->input('reason'));
        if ($reason === '') {
            return ['success' => 0, 'msg' => __('accounting::lang.voucher_cancel_reason_required')];
        }

        try {
            $reversal = $this->vouchers->cancel($voucher, $reason);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return ['success' => 0, 'msg' => LedgerService::userMessage($e)];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return ['success' => 0, 'msg' => __('messages.something_went_wrong')];
        }

        return ['success' => 1, 'msg' => __('accounting::lang.voucher_cancelled_success', [
            'no' => $voucher->voucher_no, 'ref' => optional($reversal)->ref_no ?: '-',
        ])];
    }
}
