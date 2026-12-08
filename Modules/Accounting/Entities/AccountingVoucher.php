<?php

namespace Modules\Accounting\Entities;

use App\Contact;
use App\Transaction;
use App\TransactionPayment;
use App\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A receipt (RV) or payment (PV) voucher: a numbered document of its own, linked either to a
 * payment (transaction_payment_id, posted by the auto posting engine) or directly to its entry
 * (acc_trans_mapping_id, an account voucher).
 */
class AccountingVoucher extends Model
{
    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_PAYMENT = 'payment';

    public const STATUS_POSTED = 'posted';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'accounting_vouchers';

    protected $guarded = ['id'];

    protected $casts = [
        'voucher_date' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function contact()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    public function payment()
    {
        return $this->belongsTo(TransactionPayment::class, 'transaction_payment_id');
    }

    public function mapping()
    {
        return $this->belongsTo(AccountingAccTransMapping::class, 'acc_trans_mapping_id');
    }

    public function account()
    {
        return $this->belongsTo(AccountingAccount::class, 'account_id');
    }

    public function cashAccount()
    {
        return $this->belongsTo(AccountingAccount::class, 'cash_account_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isCancelled()
    {
        return $this->status == self::STATUS_CANCELLED;
    }
}
