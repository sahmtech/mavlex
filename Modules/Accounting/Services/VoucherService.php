<?php

namespace Modules\Accounting\Services;

use App\TransactionPayment;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Entities\AccountingVoucher;
use Modules\Accounting\Utils\AccountingUtil;
use Yajra\DataTables\Facades\DataTables;

/**
 * Receipt (RV) and payment (PV) vouchers as documents of their own:
 *  - own numbering per type (RV2026/0001, PV2026/0001), not shared with POS payments;
 *  - a voucher for an invoice / contact is a payment (posted by the auto posting engine) whose
 *    payment reference is the voucher number; an account voucher posts its own entry;
 *  - a voucher is never deleted: it is cancelled with a reversing entry.
 */
class VoucherService
{
    public const PREFIX = [AccountingVoucher::TYPE_RECEIPT => 'RV', AccountingVoucher::TYPE_PAYMENT => 'PV'];

    public function __construct(protected AccountingUtil $accountingUtil)
    {
    }

    public function nextNumber($business_id, $type)
    {
        $counter = $type == AccountingVoucher::TYPE_RECEIPT ? 'receipt_voucher' : 'payment_voucher';
        $count = $this->accountingUtil->setAndGetReferenceCount($counter, $business_id);

        return $this->accountingUtil->generateReferenceNumber($counter, $count, $business_id, self::PREFIX[$type]);
    }

    /**
     * A voucher for a payment just created (against an invoice or on account).
     */
    public function registerPayment($type, TransactionPayment $payment, $contact_id = null)
    {
        $number = $this->nextNumber($payment->business_id, $type);
        $payment->payment_ref_no = $number;
        $payment->save();

        $voucher = AccountingVoucher::create([
            'business_id' => $payment->business_id,
            'voucher_type' => $type,
            'voucher_no' => $number,
            'voucher_date' => $payment->paid_on,
            'contact_id' => $contact_id ?: $payment->payment_for,
            'transaction_id' => $payment->transaction_id,
            'transaction_payment_id' => $payment->id,
            'amount' => $payment->amount,
            'method' => $payment->method,
            'note' => $payment->note,
            'status' => AccountingVoucher::STATUS_POSTED,
            'created_by' => auth()->id() ?: $payment->created_by,
        ]);
        LedgerService::audit($payment->business_id, 'created', 'voucher', $voucher->id, $number,
            __('accounting::lang.audit_voucher_created_desc', ['no' => $number, 'amount' => round((float) $payment->amount, 2)]));

        return $voucher;
    }

    /**
     * A voucher that posts its own entry (account voucher).
     */
    public function registerMapping($type, AccountingAccTransMapping $mapping, $account_id, $cash_account_id, $amount, $contact_id = null)
    {
        return AccountingVoucher::create([
            'business_id' => $mapping->business_id,
            'voucher_type' => $type,
            'voucher_no' => $mapping->ref_no,
            'voucher_date' => $mapping->operation_date,
            'contact_id' => $contact_id,
            'acc_trans_mapping_id' => $mapping->id,
            'account_id' => $account_id,
            'cash_account_id' => $cash_account_id,
            'amount' => $amount,
            'note' => $mapping->note,
            'status' => AccountingVoucher::STATUS_POSTED,
            'created_by' => $mapping->created_by,
        ]);
    }

    /**
     * Cancels a voucher with a reversing entry. A payment voucher also removes the payment, so the
     * invoice is due again; its posted entry stays, reversed.
     *
     * @return AccountingAccTransMapping|null the reversing entry
     */
    public function cancel(AccountingVoucher $voucher, $reason = null)
    {
        if ($voucher->isCancelled()) {
            throw new \InvalidArgumentException(__('accounting::lang.voucher_already_cancelled', ['no' => $voucher->voucher_no]));
        }

        return DB::transaction(function () use ($voucher, $reason) {
            $reversal = null;
            if (! empty($voucher->acc_trans_mapping_id)) {
                $mapping = AccountingAccTransMapping::where('business_id', $voucher->business_id)->findOrFail($voucher->acc_trans_mapping_id);
                $reversal = LedgerService::reverse($mapping, null, $reason);
            } elseif (! empty($voucher->transaction_payment_id)) {
                $payment = TransactionPayment::where('business_id', $voucher->business_id)->find($voucher->transaction_payment_id);
                if (! empty($payment)) {
                    // The engine may not have flushed yet: post now so there is an entry to reverse
                    app(\Modules\Accounting\Utils\AutoPostingEngine::class)->postPayment($payment->id);
                }
                $mappings = AccountingAccTransMapping::where('business_id', $voucher->business_id)
                    ->where('transaction_payment_id', $voucher->transaction_payment_id)
                    ->where('type', 'like', 'auto\_%')->whereNull('reversed_by_id')->get();
                foreach ($mappings as $mapping) {
                    $reversal = LedgerService::reverse($mapping, null, $reason);
                    // Detached from the payment, so deleting the payment leaves both entries in place
                    $mapping->transaction_payment_id = null;
                    $mapping->save();
                }
                if (! empty($payment)) {
                    $this->deletePayment($payment);
                }
            }

            $voucher->status = AccountingVoucher::STATUS_CANCELLED;
            $voucher->cancelled_at = Carbon::now();
            $voucher->cancelled_by = auth()->id();
            $voucher->cancel_reason = $reason;
            $voucher->reversal_mapping_id = optional($reversal)->id;
            $voucher->save();

            LedgerService::audit($voucher->business_id, 'cancelled', 'voucher', $voucher->id, $voucher->voucher_no,
                __('accounting::lang.audit_voucher_cancelled_desc', ['no' => $voucher->voucher_no]).(! empty($reason) ? ' - '.$reason : ''),
                ['amount' => (float) $voucher->amount, 'status' => AccountingVoucher::STATUS_POSTED],
                ['status' => AccountingVoucher::STATUS_CANCELLED, 'reversal' => optional($reversal)->ref_no]);

            return $reversal;
        });
    }

    /**
     * Same steps as the payments screen: allocations of an on-account payment and the contact's
     * advance balance are undone, and the invoice payment status recalculated.
     */
    protected function deletePayment(TransactionPayment $payment)
    {
        if (! empty($payment->transaction_id)) {
            TransactionPayment::deletePayment($payment);

            return;
        }
        $children = TransactionPayment::where('parent_id', $payment->id)->get();
        $advance = (float) $payment->amount - (float) $children->sum('amount');
        if ($advance > 0) {
            app(TransactionUtil::class)->updateContactBalance($payment->payment_for, $advance, 'deduct');
        }
        foreach ($children as $child) {
            $child->parent_id = null;
            TransactionPayment::deletePayment($child);
        }
        TransactionPayment::deletePayment($payment);
    }

    /**
     * The payment of a voucher was deleted elsewhere (payments screen): the voucher is cancelled too.
     */
    public static function paymentDeleted($payment_id)
    {
        AccountingVoucher::where('transaction_payment_id', $payment_id)
            ->where('status', AccountingVoucher::STATUS_POSTED)
            ->get()
            ->each(function ($voucher) {
                $voucher->status = AccountingVoucher::STATUS_CANCELLED;
                $voucher->cancelled_at = Carbon::now();
                $voucher->cancelled_by = auth()->id();
                $voucher->cancel_reason = __('accounting::lang.voucher_payment_deleted');
                $voucher->save();
                LedgerService::audit($voucher->business_id, 'cancelled', 'voucher', $voucher->id, $voucher->voucher_no,
                    __('accounting::lang.voucher_payment_deleted'));
            });
    }

    /**
     * DataTables list of the vouchers of one type.
     */
    public function dataTable($business_id, $type, $request, $can_print, $can_cancel)
    {
        $query = AccountingVoucher::with(['contact', 'transaction', 'account', 'cashAccount', 'payment'])
            ->where('business_id', $business_id)
            ->where('voucher_type', $type)
            ->select('accounting_vouchers.*');

        if (! empty($request->start_date) && ! empty($request->end_date)) {
            $query->whereDate('voucher_date', '>=', $request->start_date)->whereDate('voucher_date', '<=', $request->end_date);
        }
        if (! empty($request->customer_id)) {
            $query->where('contact_id', $request->customer_id);
        }
        if (! empty($request->account_id)) {
            $query->where(function ($q) use ($request) {
                $q->where('account_id', $request->account_id)->orWhere('cash_account_id', $request->account_id)
                    ->orWhereHas('payment', fn ($p) => $p->where('account_id', $request->account_id));
            });
        }
        if (! empty($request->payment_status)) {
            $query->whereHas('transaction', fn ($t) => $t->where('payment_status', $request->payment_status));
        }
        if (! empty($request->voucher_status)) {
            $query->where('status', $request->voucher_status);
        }

        $util = app(\App\Utils\Util::class);
        $methods = app(TransactionUtil::class)->payment_types(null, true, $business_id);

        return DataTables::of($query)
            ->addColumn('payment_ref_no', function ($v) {
                return e($v->voucher_no).($v->isCancelled() ? ' <span class="label label-default">'.e(__('accounting::lang.voucher_cancelled')).'</span>' : '');
            })
            ->addColumn('paid_on', fn ($v) => $util->format_date($v->voucher_date, true))
            ->editColumn('created_at', fn ($v) => $util->format_date($v->created_at, true))
            ->addColumn('voucher_number', fn ($v) => e(optional($v->transaction)->invoice_no ?: optional($v->transaction)->ref_no))
            ->addColumn('contact_id', function ($v) {
                if ($v->contact) {
                    return e($v->contact->name ?: $v->contact->supplier_business_name);
                }

                return $v->account ? e($v->account->gl_code.' - '.$v->account->name) : '';
            })
            ->addColumn('account_id', function ($v) {
                if ($v->cashAccount) {
                    return e($v->cashAccount->gl_code.' - '.$v->cashAccount->name);
                }

                return '';
            })
            ->editColumn('amount', fn ($v) => '<span class="display_currency" data-currency_symbol="true">'.$v->amount.'</span>')
            ->editColumn('method', fn ($v) => e($methods[$v->method] ?? $v->method))
            ->editColumn('note', fn ($v) => e($v->note))
            ->addColumn('status', function ($v) {
                return $v->isCancelled()
                    ? '<span class="label label-default">'.e(__('accounting::lang.voucher_cancelled')).'</span>'
                    : '<span class="label label-success">'.e(__('accounting::lang.voucher_posted')).'</span>';
            })
            ->addColumn('action', function ($v) use ($can_print, $can_cancel) {
                $html = '';
                if ($can_print) {
                    $html .= '<a target="_blank" class="btn btn-primary btn-xs" href="'.route('accounting.vouchers.print', $v->id).'"><i class="fa fa-print"></i> '.e(__('messages.print')).'</a> ';
                }
                if ($can_cancel && ! $v->isCancelled()) {
                    $html .= '<button type="button" class="btn btn-danger btn-xs cancel_voucher" data-href="'.route('accounting.vouchers.cancel', $v->id).'"><i class="fa fa-undo"></i> '.e(__('accounting::lang.voucher_cancel')).'</button>';
                }

                return $html;
            })
            ->orderColumn('paid_on', 'voucher_date $1')
            ->orderColumn('payment_ref_no', 'id $1')
            ->rawColumns(['payment_ref_no', 'amount', 'status', 'action'])
            ->make(true);
    }
}
