<?php

namespace Modules\Accounting\Utils;

use App\Contact;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Entities\AccountingAccTransMappingSettingAutoMigration;
use Modules\Accounting\Entities\AccountingMappingSettingAutoMigration;
use Modules\Accounting\Entities\CostCenter;
use Modules\Accounting\Services\LedgerService;

/**
 * Automatic posting engine.
 *
 * - Every operation (sale, return, purchase, expense, ...) is posted by its "invoice rule": the
 *   operation always goes through the customer / supplier ledger (rule line with role "contact").
 * - Every payment is posted on its own by the "payment rule" of its method: cash / bank against
 *   the customer / supplier ledger. Payments therefore work for partial, later and mixed payments.
 * - Rules apply to all branches; each line is tagged with the cost center of the operation's branch.
 * - Operations are queued while the request runs and posted when it ends, after the operation,
 *   its lines, its payments and its cost mapping have all been saved.
 */
class AutoPostingEngine
{
    /** Rule "kind" stored in payment_status for the new style rules */
    const RULE_KIND_ALL = 'all';

    /** Rule type for payment rules */
    const PAYMENT_TYPE = 'payment';

    const ROLE_CONTACT = 'contact';

    const OPENING_BALANCE_EQUITY = 'OB_EQUITY';

    /** Operation types posted by the engine and the statuses that are posted */
    const POSTABLE = [
        'sell' => ['final'],
        'sell_return' => ['final'],
        'purchase' => ['received'],
        'purchase_return' => ['final', 'received'],
        'expense' => ['final'],
        'expense_refund' => ['final'],
        'opening_stock' => ['received', 'final'],
        'stock_adjustment' => null, // any status
        'payroll' => ['final'],
        'opening_balance' => ['final'],
    ];

    /** Names used by the rules list (translation keys) */
    const RULE_NAMES = [
        'sell' => 'sales_bill',
        'sell_return' => 'sell_return_bill',
        'purchase' => 'purchase_bill',
        'purchase_return' => 'purchase_return_bill',
        'expense' => 'expens_bill',
        'opening_stock' => 'opening_stock',
        'stock_adjustment' => 'stock_adjustment_bill',
        'stock_count_shortage' => 'stock_count_shortage_bill',
        'stock_count_surplus' => 'stock_count_surplus_bill',
        'payroll' => 'payroll',
        'opening_balance' => 'contact_opening_balance_bill',
        self::PAYMENT_TYPE => 'payment_bill',
    ];

    const AMOUNT_TYPES = [
        'final_total', 'gross_amount', 'net_amount', 'net_with_shipping', 'vat_amount',
        'shipping_charges', 'discount_amount', 'cost_amount', 'total_before_tax', 'tax_amount',
        'payment_amount',
    ];

    /** Which ledger of a contact an operation uses */
    /** Operation types posted with the rule of another type, as its mirror entry */
    const MIRRORED_TYPES = ['expense_refund' => 'expense'];

    /** Stocktake documents: operation type => rule type (transactions with sub_type stock_count) */
    const STOCK_COUNT_TYPES = ['stock_adjustment' => 'stock_count_shortage', 'opening_stock' => 'stock_count_surplus'];

    /** Accounts of the standard chart added after the first charts were created: made on demand */
    const ON_DEMAND_ACCOUNTS = ['51107', '43502'];

    const CUSTOMER_TYPES = ['sell', 'sell_return'];

    const SUPPLIER_TYPES = ['purchase', 'purchase_return', 'expense', 'expense_refund'];

    /**
     * Default rule lines, by account code of the standard chart of accounts.
     * [entry number, account code | OB_EQUITY | null, role, debit/credit, amount type]
     */
    const DEFAULT_LINES = [
        'sell' => [
            [1, '11301', self::ROLE_CONTACT, 'debit', 'final_total'],
            [1, '41101', null, 'credit', 'gross_amount'],
            [1, '42201', null, 'debit', 'discount_amount'],
            [1, '21301', null, 'credit', 'vat_amount'],
            [1, '41206', null, 'credit', 'shipping_charges'],
            [2, '51101', null, 'debit', 'cost_amount'],
            [2, '11505', null, 'credit', 'cost_amount'],
        ],
        'sell_return' => [
            [1, '42101', null, 'debit', 'gross_amount'],
            [1, '42201', null, 'credit', 'discount_amount'],
            [1, '21301', null, 'debit', 'vat_amount'],
            [1, '41206', null, 'debit', 'shipping_charges'],
            [1, '11301', self::ROLE_CONTACT, 'credit', 'final_total'],
            [2, '11505', null, 'debit', 'cost_amount'],
            [2, '51101', null, 'credit', 'cost_amount'],
        ],
        'purchase' => [
            [1, '11505', null, 'debit', 'net_with_shipping'],
            [1, '11901', null, 'debit', 'vat_amount'],
            [1, '21101', self::ROLE_CONTACT, 'credit', 'final_total'],
        ],
        'purchase_return' => [
            [1, '21101', self::ROLE_CONTACT, 'debit', 'final_total'],
            [1, '11505', null, 'credit', 'net_with_shipping'],
            [1, '11901', null, 'credit', 'vat_amount'],
        ],
        'expense' => [
            [1, '56401', null, 'debit', 'net_with_shipping'],
            [1, '11901', null, 'debit', 'vat_amount'],
            [1, '21206', self::ROLE_CONTACT, 'credit', 'final_total'],
        ],
        'opening_stock' => [
            [1, '11505', null, 'debit', 'final_total'],
            [1, self::OPENING_BALANCE_EQUITY, null, 'credit', 'final_total'],
        ],
        'stock_adjustment' => [
            [1, '51106', null, 'debit', 'final_total'],
            [1, '11505', null, 'credit', 'final_total'],
        ],
        'stock_count_shortage' => [
            [1, '51107', null, 'debit', 'final_total'],
            [1, '11505', null, 'credit', 'final_total'],
        ],
        'stock_count_surplus' => [
            [1, '11505', null, 'debit', 'final_total'],
            [1, '43502', null, 'credit', 'final_total'],
        ],
        'payroll' => [
            [1, '53101', null, 'debit', 'final_total'],
            [1, '21201', self::ROLE_CONTACT, 'credit', 'final_total'],
        ],
        'opening_balance' => [
            [1, '11301', self::ROLE_CONTACT, 'debit', 'final_total'],
            [1, self::OPENING_BALANCE_EQUITY, null, 'credit', 'final_total'],
        ],
    ];

    /** Default cash / bank account of each payment method (money received = debit) */
    const DEFAULT_METHOD_ACCOUNTS = [
        'cash' => '11101',
        'card' => '11201',
        'cheque' => '11201',
        'bank_transfer' => '11201',
        'other' => '11101',
    ];

    const DEFAULT_CUSTOM_METHOD_ACCOUNT = '11101';

    protected static $queuedTransactions = [];

    protected static $queuedPayments = [];

    protected static $flushRegistered = false;

    protected $accountingUtil;

    protected $costCenters = [];

    protected $businessEnabled = [];

    public function __construct(AccountingUtil $accountingUtil = null)
    {
        $this->accountingUtil = $accountingUtil ?: new AccountingUtil();
    }

    /* ------------------------------------------------------------------ */
    /* Queue (filled by model events, flushed when the request ends)       */
    /* ------------------------------------------------------------------ */

    public static function queueTransaction($transaction_id)
    {
        if (! empty($transaction_id)) {
            static::$queuedTransactions[$transaction_id] = true;
            static::registerFlush();
        }
    }

    public static function queuePayment($payment_id)
    {
        if (! empty($payment_id)) {
            static::$queuedPayments[$payment_id] = true;
            static::registerFlush();
        }
    }

    protected static function registerFlush()
    {
        if (static::$flushRegistered) {
            return;
        }
        static::$flushRegistered = true;
        app()->terminating(function () {
            static::flushQueue();
        });
    }

    public static function flushQueue()
    {
        $transactions = array_keys(static::$queuedTransactions);
        $payments = array_keys(static::$queuedPayments);
        static::$queuedTransactions = [];
        static::$queuedPayments = [];
        static::$flushRegistered = false;

        if (empty($transactions) && empty($payments)) {
            return;
        }

        $engine = app(static::class);
        foreach ($transactions as $id) {
            $engine->safely(function () use ($engine, $id) {
                $engine->postTransaction($id);
            });
        }
        foreach ($payments as $id) {
            $engine->safely(function () use ($engine, $id) {
                $engine->postPayment($id);
            });
        }
    }

    protected function safely(callable $callback)
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            Log::error('Auto posting: '.$e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Operations                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Posts (or re-posts) the invoice entry of an operation.
     *
     * @return string posted | skipped | removed | failed
     */
    public function postTransaction($transaction_id)
    {
        $transaction = Transaction::find($transaction_id);
        if (empty($transaction)) {
            $this->removeTransactionEntries($transaction_id);

            return 'removed';
        }

        $type = $transaction->type;
        if (! array_key_exists($type, self::POSTABLE) || ! $this->isEnabled($transaction->business_id)) {
            return 'skipped';
        }

        if (! $this->isPostableStatus($transaction)) {
            $this->removeTransactionEntries($transaction->id);

            return 'removed';
        }

        // A stocktake shortage / surplus has its own rule and its own entry type
        $type = self::ruleType($transaction);

        $rule = $this->findInvoiceRule($transaction->business_id, self::MIRRORED_TYPES[$type] ?? $type, $transaction->location_id);
        if (empty($rule)) {
            return 'skipped';
        }

        try {
            $amounts = $this->transactionAmounts($transaction);
            $side = $this->contactSide($transaction);
            $cost_center_id = $this->branchCostCenterId($transaction->business_id, $transaction->location_id);

            $entries = [];
            foreach ($rule->lines as $line) {
                $amount = round((float) ($amounts[$line->amount] ?? 0), 2);
                if ($amount == 0) {
                    continue;
                }
                $line_type = $line->type;
                if ($amount < 0) {
                    $amount = -$amount;
                    $line_type = $line_type == 'debit' ? 'credit' : 'debit';
                }

                $account_id = $line->account_role == self::ROLE_CONTACT
                    ? $this->contactAccountId($transaction->business_id, $transaction->contact_id, $side, $line->accounting_account_id)
                    : $line->accounting_account_id;
                if (empty($account_id)) {
                    throw new \RuntimeException(__('accounting::lang.auto_post_no_account', ['amount' => __('accounting::lang.autoMigration.'.$line->amount)]));
                }

                $entries[$line->journal_entry_number][] = [
                    'accounting_account_id' => $account_id,
                    'type' => $line_type,
                    'amount' => $amount,
                    'cost_center_id' => $line->cost_center_id ?: $cost_center_id,
                    'map_type' => $line->account_role == self::ROLE_CONTACT ? 'contact' : null,
                ];
            }

            // A supplier opening balance is the mirror of a customer one; an expense refund of an expense
            if (($type == 'opening_balance' && $side == 'supplier') || isset(self::MIRRORED_TYPES[$type])) {
                foreach ($entries as &$entry_lines) {
                    foreach ($entry_lines as &$entry_line) {
                        $entry_line['type'] = $entry_line['type'] == 'debit' ? 'credit' : 'debit';
                    }
                }
                unset($entry_lines, $entry_line);
            }

            $this->storeEntries(
                $transaction->business_id,
                'auto_'.$type,
                $entries,
                $transaction->transaction_date,
                self::transactionRef($transaction),
                $this->transactionNote($transaction),
                $transaction->created_by,
                $transaction->id,
                null
            );
        } catch (\Throwable $e) {
            $this->logFailure($transaction->business_id, $transaction->id, null, $type, self::transactionRef($transaction), $e);

            return 'failed';
        }

        return 'posted';
    }

    public function removeTransactionEntries($transaction_id)
    {
        $this->removeEntriesOrLog('transaction_id', $transaction_id);
    }

    /**
     * Removal outside a re-posting (source deleted / no longer postable): a failure (e.g. a closed
     * current period) is kept in the posting log, where it can be retried.
     */
    protected function removeEntriesOrLog($column, $id)
    {
        try {
            $this->removeEntries($column, $id);
        } catch (\Throwable $e) {
            $mapping = $this->postedMappings($column, $id)->first();
            if (! empty($mapping)) {
                $this->logFailure($mapping->business_id, $mapping->transaction_id, $mapping->transaction_payment_id,
                    $column == 'transaction_id' ? str_replace('auto_', '', $mapping->type) : self::PAYMENT_TYPE, $mapping->ref_no, $e);
            }
            throw $e;
        }
    }

    /**
     * Rule (and entry) type of an operation.
     */
    public static function ruleType($transaction)
    {
        if ($transaction->sub_type == 'stock_count' && isset(self::STOCK_COUNT_TYPES[$transaction->type])) {
            return self::STOCK_COUNT_TYPES[$transaction->type];
        }

        return $transaction->type;
    }

    /**
     * Makes sure the stocktake rules exist: created like the rule they derive from (stock adjustment /
     * opening stock), active with their default lines when that rule is active. Only for businesses that
     * already use the automatic posting rules.
     */
    public function ensureStockCountRules($business_id, $user_id)
    {
        $bases = ['stock_count_shortage' => 'stock_adjustment', 'stock_count_surplus' => 'opening_stock'];
        foreach ($bases as $type => $base_type) {
            $exists = AccountingMappingSettingAutoMigration::where('business_id', $business_id)
                ->where('type', $type)
                ->where('payment_status', self::RULE_KIND_ALL)
                ->exists();
            if ($exists) {
                continue;
            }
            $base = AccountingMappingSettingAutoMigration::where('business_id', $business_id)
                ->where('type', $base_type)
                ->where('payment_status', self::RULE_KIND_ALL)
                ->whereNull('location_id')
                ->orderBy('id')
                ->first();
            if (empty($base)) {
                continue;
            }

            $rule = AccountingMappingSettingAutoMigration::create([
                'name' => self::RULE_NAMES[$type],
                'type' => $type,
                'location_id' => null,
                'status' => 'final',
                'payment_status' => self::RULE_KIND_ALL,
                'method' => null,
                'created_by' => $user_id,
                'business_id' => $business_id,
                'active' => false,
            ]);
            if ($base->active) {
                $this->applyDefaultLines($rule, $user_id);
                $rule->active = AccountingAccTransMappingSettingAutoMigration::where('mapping_setting_id', $rule->id)->exists();
                $rule->save();
            }
        }
    }

    protected function isPostableStatus($transaction)
    {
        if (! empty($transaction->is_suspend)) {
            return false;
        }
        $statuses = self::POSTABLE[$transaction->type];

        return $statuses === null || in_array($transaction->status, $statuses);
    }

    /**
     * Customer or supplier ledger of the operation's contact.
     */
    protected function contactSide($transaction)
    {
        if (in_array($transaction->type, self::CUSTOMER_TYPES)) {
            return 'customer';
        }
        if (in_array($transaction->type, self::SUPPLIER_TYPES)) {
            return 'supplier';
        }
        if ($transaction->type == 'opening_balance' && ! empty($transaction->contact_id)) {
            $contact_type = Contact::where('id', $transaction->contact_id)->value('type');

            return $contact_type == 'supplier' ? 'supplier' : 'customer';
        }

        return null;
    }

    /**
     * The amounts a rule line can use.
     */
    public function transactionAmounts($transaction)
    {
        $final = (float) $transaction->final_total;
        $vat = (float) $transaction->tax_amount;
        if ($vat == 0) {
            $vat = $this->lineTax($transaction);
        }
        $shipping = in_array($transaction->type, ['sell', 'purchase', 'expense']) ? (float) $transaction->shipping_charges : 0;

        $discount = (float) $transaction->discount_amount;
        if ($transaction->discount_type == 'percentage') {
            $discount = (float) $transaction->total_before_tax * $discount / 100;
        }

        $net = $final - $vat - $shipping;

        return [
            'final_total' => $final,
            'vat_amount' => $vat,
            'tax_amount' => $vat,
            'shipping_charges' => $shipping,
            'discount_amount' => $discount,
            'net_amount' => $net,
            'gross_amount' => $net + $discount,
            'net_with_shipping' => $final - $vat,
            'total_before_tax' => $net + $discount,
            'cost_amount' => $this->costAmount($transaction),
            'payment_amount' => 0,
        ];
    }

    protected function lineTax($transaction)
    {
        if ($transaction->type == 'sell') {
            return (float) DB::table('transaction_sell_lines')->where('transaction_id', $transaction->id)
                ->whereNull('parent_sell_line_id')->sum(DB::raw('item_tax * quantity'));
        }
        if ($transaction->type == 'purchase') {
            return (float) DB::table('purchase_lines')->where('transaction_id', $transaction->id)
                ->sum(DB::raw('item_tax * quantity'));
        }
        // Returns keep the tax on the lines of the original operation, with the returned quantity.
        if ($transaction->type == 'purchase_return') {
            $parent = $transaction->return_parent_id ?: $transaction->id;

            return (float) DB::table('purchase_lines')->where('transaction_id', $parent)
                ->sum(DB::raw('item_tax * quantity_returned'));
        }
        if ($transaction->type == 'sell_return' && $transaction->return_parent_id) {
            return (float) DB::table('transaction_sell_lines')->where('transaction_id', $transaction->return_parent_id)
                ->whereNull('parent_sell_line_id')->sum(DB::raw('item_tax * quantity_returned'));
        }

        return 0;
    }

    /**
     * Cost of goods sold of a sale (or returned by a sale return), from the purchase lines the
     * sold quantities were taken from. Lines without a stock mapping use the default purchase price.
     */
    protected function costAmount($transaction)
    {
        if ($transaction->type == 'stock_adjustment') {
            return (float) $transaction->final_total;
        }
        if (! in_array($transaction->type, ['sell', 'sell_return'])) {
            return 0;
        }

        $sell_transaction_id = $transaction->type == 'sell' ? $transaction->id : $transaction->return_parent_id;
        if (empty($sell_transaction_id)) {
            return 0;
        }
        $quantity_column = $transaction->type == 'sell' ? 'quantity' : 'qty_returned';

        $mapped = DB::table('transaction_sell_lines_purchase_lines as m')
            ->join('transaction_sell_lines as s', 's.id', '=', 'm.sell_line_id')
            ->join('purchase_lines as p', 'p.id', '=', 'm.purchase_line_id')
            ->where('s.transaction_id', $sell_transaction_id)
            ->sum(DB::raw("m.$quantity_column * p.purchase_price"));

        // Stock items sold without a purchase line mapping
        $line_quantity = $transaction->type == 'sell' ? 's.quantity' : 's.quantity_returned';
        $unmapped = DB::table('transaction_sell_lines as s')
            ->join('products as pr', 'pr.id', '=', 's.product_id')
            ->join('variations as v', 'v.id', '=', 's.variation_id')
            ->where('s.transaction_id', $sell_transaction_id)
            ->where('pr.enable_stock', 1)
            ->whereNull('s.parent_sell_line_id')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('transaction_sell_lines_purchase_lines as m2')
                    ->whereColumn('m2.sell_line_id', 's.id');
            })
            ->sum(DB::raw("$line_quantity * v.default_purchase_price"));

        return (float) $mapped + (float) $unmapped;
    }

    protected function transactionNote($transaction)
    {
        $label = __('accounting::lang.autoMigration.'.$transaction->type);

        return __('accounting::lang.auto_post_note', ['type' => $label, 'ref' => self::transactionRef($transaction)]);
    }

    /* ------------------------------------------------------------------ */
    /* Payments                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * @return string posted | skipped | removed | failed
     */
    public function postPayment($payment_id)
    {
        $payment = TransactionPayment::find($payment_id);
        if (empty($payment)) {
            \Modules\Accounting\Services\VoucherService::paymentDeleted($payment_id);
            $this->removePaymentEntries($payment_id);

            return 'removed';
        }

        // Allocations of an on-account payment belong to their parent; paying from an advance
        // balance moves no money.
        if (! empty($payment->parent_id) || $payment->method == 'advance' || (float) $payment->amount == 0) {
            $this->removePaymentEntries($payment->id);

            return 'removed';
        }

        if (! $this->isEnabled($payment->business_id)) {
            return 'skipped';
        }

        $transaction = ! empty($payment->transaction_id) ? Transaction::find($payment->transaction_id) : null;
        $location_id = $transaction->location_id ?? null;

        $rule = $this->findPaymentRule($payment->business_id, $payment->method, $location_id);
        if (empty($rule)) {
            // Only report it when the operation itself is posted automatically
            if (! empty($transaction) && $this->findInvoiceRule($payment->business_id, $transaction->type, $location_id)) {
                $this->logFailure($payment->business_id, $transaction->id, $payment->id, self::PAYMENT_TYPE, self::paymentRef($payment),
                    new \RuntimeException(__('accounting::lang.auto_post_no_payment_rule', ['method' => $payment->method])));

                return 'failed';
            }

            return 'skipped';
        }

        try {
            $incoming = $this->isIncoming($payment, $transaction);

            $contact_id = $transaction->contact_id ?? $payment->payment_for;
            if (! empty($transaction)) {
                $side = $this->contactSide($transaction);
            } else {
                $side = $incoming ? 'customer' : 'supplier';
            }

            // Fallback for operations without a contact ledger (e.g. expenses, payroll): the
            // counterparty account of the operation's own rule
            $fallback = null;
            if (! empty($transaction)) {
                $invoice_rule = $this->findInvoiceRule($payment->business_id, self::MIRRORED_TYPES[$transaction->type] ?? $transaction->type, $location_id);
                $contact_line = $invoice_rule ? $invoice_rule->lines->firstWhere('account_role', self::ROLE_CONTACT) : null;
                $fallback = $contact_line->accounting_account_id ?? null;
            }

            $cost_center_id = $this->branchCostCenterId($payment->business_id, $location_id);
            $amount = round((float) $payment->amount, 2);

            $lines = [];
            foreach ($rule->lines as $line) {
                if ($line->account_role == self::ROLE_CONTACT) {
                    $account_id = $this->contactAccountId($payment->business_id, $contact_id, $side, $fallback ?: $line->accounting_account_id, empty($transaction));
                } else {
                    $account_id = $line->accounting_account_id;
                }
                if (empty($account_id)) {
                    throw new \RuntimeException(__('accounting::lang.auto_post_no_contact_account'));
                }

                // The rule describes money received; money paid out is the mirror entry
                $line_type = $incoming ? $line->type : ($line->type == 'debit' ? 'credit' : 'debit');

                $lines[] = [
                    'accounting_account_id' => $account_id,
                    'type' => $line_type,
                    'amount' => $amount,
                    'cost_center_id' => $line->cost_center_id ?: $cost_center_id,
                    'map_type' => $line->account_role == self::ROLE_CONTACT ? 'contact' : null,
                ];
            }

            $note = __('accounting::lang.auto_post_payment_note', [
                'ref' => self::paymentRef($payment),
                'invoice' => $transaction ? self::transactionRef($transaction)
                    : (DB::table('contacts')->where('id', $contact_id)->value(DB::raw('COALESCE(NULLIF(name, ""), supplier_business_name)')) ?: '-'),
            ]);

            $this->storeEntries(
                $payment->business_id,
                'auto_payment',
                [1 => $lines],
                $payment->paid_on,
                self::paymentRef($payment),
                $note,
                $payment->created_by,
                $transaction->id ?? null,
                $payment->id
            );
        } catch (\Throwable $e) {
            $this->logFailure($payment->business_id, $transaction->id ?? null, $payment->id, self::PAYMENT_TYPE, self::paymentRef($payment), $e);

            return 'failed';
        }

        return 'posted';
    }

    public function removePaymentEntries($payment_id)
    {
        $this->removeEntriesOrLog('transaction_payment_id', $payment_id);
    }

    /**
     * Money received (true) or paid out (false).
     */
    protected function isIncoming($payment, $transaction)
    {
        if (empty($transaction)) {
            return $payment->payment_type != 'debit';
        }

        if ($transaction->type == 'opening_balance') {
            $incoming = $this->contactSide($transaction) != 'supplier';
        } else {
            $incoming = in_array($transaction->type, ['sell', 'purchase_return', 'expense_refund']);
        }

        return ! empty($payment->is_return) ? ! $incoming : $incoming;
    }

    /* ------------------------------------------------------------------ */
    /* Storage                                                             */
    /* ------------------------------------------------------------------ */

    /** Reference shown on the entry: some operations (opening stock, adjustments) have no number. */
    protected static function transactionRef($transaction)
    {
        return $transaction->invoice_no ?: ($transaction->ref_no ?: '#'.$transaction->id);
    }

    protected static function paymentRef($payment)
    {
        return $payment->payment_ref_no ?: '#'.$payment->id;
    }

    /**
     * Replaces the automatic documents of an operation / payment with the given entries.
     *
     * @param  array  $entries  [entry number => lines]
     */
    protected function storeEntries($business_id, $type, array $entries, $date, $ref_no, $note, $user_id, $transaction_id, $payment_id)
    {
        foreach ($entries as $number => $lines) {
            $entries[$number] = $this->balanceEntry($lines);
            if (empty($entries[$number])) {
                unset($entries[$number]);
            }
        }

        // Nothing changed since the last posting (e.g. only the payment status of the invoice changed):
        // keep the entry as it is
        if ($this->sameAsPosted($type, $entries, $date, $ref_no, $note, $transaction_id, $payment_id)) {
            $this->clearFailures($business_id, $transaction_id, $payment_id);

            return;
        }

        $this->assertPeriodOpen($business_id, $date);

        DB::transaction(function () use ($business_id, $type, $entries, $date, $ref_no, $note, $user_id, $transaction_id, $payment_id) {
            if (! empty($payment_id)) {
                $this->removeEntries('transaction_payment_id', $payment_id, 'replaced');
            } else {
                $this->removeEntries('transaction_id', $transaction_id, 'replaced');
            }

            foreach ($entries as $lines) {
                $mapping = new AccountingAccTransMapping();
                $mapping->business_id = $business_id;
                $mapping->ref_no = (string) ($ref_no ?: "-");
                $mapping->type = $type;
                $mapping->note = $note;
                $mapping->created_by = $user_id;
                $mapping->operation_date = $date;
                $mapping->transaction_id = $transaction_id;
                $mapping->transaction_payment_id = $payment_id;
                $mapping->save();

                foreach ($lines as $line) {
                    AccountingAccountsTransaction::create([
                        'acc_trans_mapping_id' => $mapping->id,
                        'accounting_account_id' => $line['accounting_account_id'],
                        'type' => $line['type'],
                        'amount' => $line['amount'],
                        'sub_type' => $type,
                        'map_type' => $line['map_type'],
                        'cost_center_id' => $line['cost_center_id'],
                        'transaction_id' => $transaction_id,
                        'transaction_payment_id' => $payment_id,
                        'created_by' => $user_id,
                        'operation_date' => $date,
                    ]);
                }
            }

            $this->clearFailures($business_id, $transaction_id, $payment_id);
        });
    }

    /**
     * Each entry must balance; a rounding difference of a few cents is put on the largest line.
     */
    protected function balanceEntry(array $lines)
    {
        $lines = array_values(array_filter($lines, function ($l) {
            return $l['amount'] > 0;
        }));
        if (empty($lines)) {
            return [];
        }

        $debit = round(array_sum(array_map(fn ($l) => $l['type'] == 'debit' ? $l['amount'] : 0, $lines)), 2);
        $credit = round(array_sum(array_map(fn ($l) => $l['type'] == 'credit' ? $l['amount'] : 0, $lines)), 2);
        $diff = round($debit - $credit, 2);
        if ($diff == 0) {
            return $lines;
        }
        if (abs($diff) > 0.05) {
            throw new \RuntimeException(__('accounting::lang.auto_post_unbalanced', ['debit' => $debit, 'credit' => $credit]));
        }

        $short_side = $diff > 0 ? 'credit' : 'debit';
        $index = null;
        foreach ($lines as $i => $l) {
            if ($l['type'] == $short_side && ($index === null || $l['amount'] > $lines[$index]['amount'])) {
                $index = $i;
            }
        }
        if ($index === null) {
            throw new \RuntimeException(__('accounting::lang.auto_post_unbalanced', ['debit' => $debit, 'credit' => $credit]));
        }
        $lines[$index]['amount'] = round($lines[$index]['amount'] + abs($diff), 2);

        return $lines;
    }

    /**
     * The automatic entries currently owned by an operation / payment (not yet reversed).
     */
    protected function postedMappings($column, $id)
    {
        $query = AccountingAccTransMapping::where($column, $id)
            ->where('type', 'like', 'auto\_%')
            ->whereNull('reversed_by_id');
        if ($column == 'transaction_id') {
            $query->whereNull('transaction_payment_id');
        }

        return $query->orderBy('id')->get();
    }

    /**
     * Removes the automatic entries of an operation / payment: deleted (and logged) in an open
     * period, reversed in the current period when the original falls in a closed one.
     */
    protected function removeEntries($column, $id, $reason = 'deleted')
    {
        if (empty($id)) {
            return;
        }
        foreach ($this->postedMappings($column, $id) as $mapping) {
            LedgerService::removeAutoEntry($mapping, $reason);
        }
    }

    /**
     * Whether the entries to post are exactly the ones already posted.
     */
    protected function sameAsPosted($type, array $entries, $date, $ref_no, $note, $transaction_id, $payment_id)
    {
        $mappings = ! empty($payment_id)
            ? $this->postedMappings('transaction_payment_id', $payment_id)
            : $this->postedMappings('transaction_id', $transaction_id);
        if ($mappings->count() != count($entries) || $mappings->isEmpty()) {
            return false;
        }

        $signature = function ($lines) {
            $rows = [];
            foreach ($lines as $l) {
                $l = (array) $l;
                $rows[] = implode('|', [$l['accounting_account_id'], $l['type'], number_format((float) $l['amount'], 2, '.', ''),
                    (int) ($l['cost_center_id'] ?? 0), (string) ($l['map_type'] ?? '')]);
            }
            sort($rows);

            return implode(';', $rows);
        };

        $posted = [];
        foreach ($mappings as $mapping) {
            if ($mapping->type != $type || (string) $mapping->ref_no != (string) ($ref_no ?: '-') || (string) $mapping->note != (string) $note
                || strtotime($mapping->operation_date) != strtotime($date)) {
                return false;
            }
            $posted[] = $signature(AccountingAccountsTransaction::where('acc_trans_mapping_id', $mapping->id)
                ->get(['accounting_account_id', 'type', 'amount', 'cost_center_id', 'map_type'])->map->toArray());
        }
        $new = array_map($signature, array_values($entries));
        sort($posted);
        sort($new);

        return $posted === $new;
    }

    protected function assertPeriodOpen($business_id, $date)
    {
        if (LedgerService::isLocked($business_id, $date)) {
            throw new \Modules\Accounting\Exceptions\PeriodLockedException(
                __('accounting::lang.auto_post_period_locked', ['period' => date('Y-m', strtotime($date))])
            );
        }
    }

    /* ------------------------------------------------------------------ */
    /* Rules                                                               */
    /* ------------------------------------------------------------------ */

    public function findInvoiceRule($business_id, $type, $location_id = null)
    {
        return $this->findRule($business_id, $type, null, $location_id);
    }

    public function findPaymentRule($business_id, $method, $location_id = null)
    {
        return $this->findRule($business_id, self::PAYMENT_TYPE, $method, $location_id);
    }

    /**
     * Active new-style rule; a rule for the operation's branch wins over the all-branches rule.
     */
    protected function findRule($business_id, $type, $method, $location_id)
    {
        $query = AccountingMappingSettingAutoMigration::where('business_id', $business_id)
            ->where('type', $type)
            ->where('payment_status', self::RULE_KIND_ALL)
            ->where('active', 1)
            ->where(function ($q) use ($location_id) {
                $q->whereNull('location_id');
                if (! empty($location_id)) {
                    $q->orWhere('location_id', $location_id);
                }
            })
            ->orderByRaw('location_id IS NULL')
            ->orderBy('id');
        if ($type == self::PAYMENT_TYPE) {
            $query->where('method', $method);
        }

        foreach ($query->get() as $rule) {
            $lines = AccountingAccTransMappingSettingAutoMigration::where('mapping_setting_id', $rule->id)->get();
            if ($lines->isNotEmpty()) {
                $rule->setRelation('lines', $lines);

                return $rule;
            }
        }

        return null;
    }

    protected function isEnabled($business_id)
    {
        if (! array_key_exists($business_id, $this->businessEnabled)) {
            $module_util = app(ModuleUtil::class);
            if (auth()->check()) {
                $enabled = $module_util->hasThePermissionInSubscription($business_id, 'accounting_module');
            } elseif ($module_util->isSuperadminInstalled()) {
                // Scheduled jobs / API calls have no logged-in user: check the package directly.
                $package = \Modules\Superadmin\Entities\Subscription::active_subscription($business_id);
                $enabled = ! empty($package['package_details']['accounting_module']);
            } else {
                $enabled = true;
            }
            $this->businessEnabled[$business_id] = (bool) $enabled;
        }

        return $this->businessEnabled[$business_id];
    }

    /**
     * Checks that every entry of a rule balances for any operation, using sample amounts.
     *
     * @return array errors (empty when the rule is valid)
     */
    public static function validateRuleLines(array $lines)
    {
        $samples = [
            ['final_total' => 115, 'vat_amount' => 15, 'shipping_charges' => 0, 'discount_amount' => 0, 'cost_amount' => 60],
            ['final_total' => 125.5, 'vat_amount' => 15, 'shipping_charges' => 10.5, 'discount_amount' => 20, 'cost_amount' => 47],
        ];
        $by_entry = [];
        foreach ($lines as $line) {
            $by_entry[$line['journal_entry_number']][] = $line;
        }

        $errors = [];
        foreach ($by_entry as $number => $entry_lines) {
            foreach ($samples as $s) {
                $net = $s['final_total'] - $s['vat_amount'] - $s['shipping_charges'];
                $amounts = $s + [
                    'tax_amount' => $s['vat_amount'],
                    'net_amount' => $net,
                    'gross_amount' => $net + $s['discount_amount'],
                    'total_before_tax' => $net + $s['discount_amount'],
                    'net_with_shipping' => $s['final_total'] - $s['vat_amount'],
                    'payment_amount' => $s['final_total'],
                ];
                $total = 0;
                foreach ($entry_lines as $line) {
                    $value = $amounts[$line['amount']] ?? 0;
                    $total += $line['type'] == 'debit' ? $value : -$value;
                }
                if (round($total, 2) != 0) {
                    $errors[] = __('accounting::lang.auto_rule_unbalanced', ['entry' => $number]);
                    break;
                }
            }
        }

        return $errors;
    }

    /**
     * Fills a rule without lines with the default accounts of the chart.
     *
     * @return int number of lines created
     */
    public function applyDefaultLines(AccountingMappingSettingAutoMigration $rule, $user_id)
    {
        if (AccountingAccTransMappingSettingAutoMigration::where('mapping_setting_id', $rule->id)->exists()) {
            return 0;
        }

        $created = 0;
        foreach ($this->defaultLineDefinitions($rule) as [$entry, $code, $role, $type, $amount]) {
            $account_id = $this->resolveDefaultLineAccount($rule->business_id, $code, $role, $user_id);
            if (empty($account_id) && $role != self::ROLE_CONTACT) {
                continue;
            }

            AccountingAccTransMappingSettingAutoMigration::create([
                'business_id' => $rule->business_id,
                'mapping_setting_id' => $rule->id,
                'accounting_account_id' => $account_id,
                'account_role' => $role,
                'type' => $type,
                'amount' => $amount,
                'journal_entry_number' => $entry,
                'sub_type' => 'auto_posting',
                'created_by' => $user_id,
                'operation_date' => now(),
            ]);
            $created++;
        }

        return $created;
    }

    /** [entry, gl code, role, debit|credit, amount] of the default lines of a rule */
    protected function defaultLineDefinitions(AccountingMappingSettingAutoMigration $rule)
    {
        if ($rule->type == self::PAYMENT_TYPE) {
            $code = self::DEFAULT_METHOD_ACCOUNTS[$rule->method] ?? self::DEFAULT_CUSTOM_METHOD_ACCOUNT;

            return [
                [1, $code, null, 'debit', 'payment_amount'],
                [1, null, self::ROLE_CONTACT, 'credit', 'payment_amount'],
            ];
        }

        return self::DEFAULT_LINES[$rule->type] ?? [];
    }

    /**
     * Account of a default line. $user_id null = preview: nothing is created in the chart.
     */
    protected function resolveDefaultLineAccount($business_id, $code, $role, $user_id)
    {
        $account_id = $this->defaultAccountId($business_id, $code, $user_id);
        // A contact line from a parent account (e.g. 11301) only gives the place of the
        // contact ledgers: there is no fixed fallback account
        if ($role == self::ROLE_CONTACT && ! empty($account_id) && AccountingAccount::where('parent_account_id', $account_id)->exists()) {
            return null;
        }

        return $account_id;
    }

    /**
     * The lines a rule without lines gets on activation, without saving anything.
     */
    public function previewDefaultLines(AccountingMappingSettingAutoMigration $rule)
    {
        $lines = collect();
        foreach ($this->defaultLineDefinitions($rule) as [$entry, $code, $role, $type, $amount]) {
            $account_id = $this->resolveDefaultLineAccount($rule->business_id, $code, $role, null);
            if (empty($account_id) && $role != self::ROLE_CONTACT) {
                continue;
            }
            $lines->push((object) [
                'journal_entry_number' => $entry,
                'accounting_account_id' => $account_id,
                'account_role' => $role,
                'type' => $type,
                'amount' => $amount,
                'cost_center_id' => null,
            ]);
        }

        return $lines;
    }

    protected function defaultAccountId($business_id, $code, $user_id)
    {
        if (empty($code)) {
            return null;
        }
        if ($code == self::OPENING_BALANCE_EQUITY && empty($user_id)) {
            // Preview: the existing opening balance account, never created here
            return AccountingAccount::where('business_id', $business_id)->where('gl_code', '31502')->value('id');
        }
        if ($code == self::OPENING_BALANCE_EQUITY) {
            try {
                return $this->accountingUtil->openingBalanceEquityAccountId($business_id, $user_id);
            } catch (\Throwable $e) {
                return null;
            }
        }

        $account_id = AccountingAccount::where('business_id', $business_id)->where('gl_code', $code)->value('id');
        if (empty($account_id) && ! empty($user_id) && in_array($code, self::ON_DEMAND_ACCOUNTS)) {
            $account_id = AccountingUtil::createDefaultChartAccount($business_id, $code, $user_id);
        }

        return $account_id;
    }

    /* ------------------------------------------------------------------ */
    /* Contacts and branches                                               */
    /* ------------------------------------------------------------------ */

    /**
     * Ledger account of a contact (created on demand), or the fallback account.
     */
    public function contactAccountId($business_id, $contact_id, $side, $fallback = null, $either_side = false)
    {
        if (! empty($contact_id) && ! empty($side)) {
            $contact = Contact::where('business_id', $business_id)->find($contact_id);
            if (! empty($contact)) {
                $columns = $side == 'supplier'
                    ? ['supplier_accounting_account_id', 'accounting_account_id']
                    : ['accounting_account_id', 'supplier_accounting_account_id'];
                if (! $either_side) {
                    $columns = [$columns[0]];
                }

                foreach ($columns as $column) {
                    if (empty($contact->{$column})) {
                        AccountingUtil::createContactLedger($contact);
                        $contact->refresh();
                    }
                    if (! empty($contact->{$column})) {
                        return $contact->{$column};
                    }
                }
            }
        }

        if (! empty($fallback) && ! AccountingAccount::where('parent_account_id', $fallback)->exists()) {
            return $fallback;
        }

        return null;
    }

    /**
     * Cost center of a branch, created on first use. Revenues and expenses of each branch can then
     * be reported separately from the same chart of accounts.
     */
    public function branchCostCenterId($business_id, $location_id)
    {
        if (empty($location_id)) {
            return null;
        }
        $key = $business_id.'-'.$location_id;
        if (array_key_exists($key, $this->costCenters)) {
            return $this->costCenters[$key];
        }

        $center = CostCenter::where('business_id', $business_id)
            ->where('business_location_id', $location_id)
            ->orderByRaw('parent_id IS NOT NULL')
            ->orderBy('id')
            ->first();

        if (empty($center)) {
            $location = DB::table('business_locations')->where('business_id', $business_id)->where('id', $location_id)->first();
            if (empty($location)) {
                return $this->costCenters[$key] = null;
            }

            // Location names often already start with "فرع" / "Branch": do not repeat it.
            $location_name = trim($location->name);
            $name = preg_match('/^(فرع|branch)(\s|$)/iu', $location_name)
                ? $location_name
                : __('accounting::lang.branch_cost_center_name', ['name' => $location_name]);
            $name = mb_substr($name, 0, 191);
            $exists = CostCenter::where('business_id', $business_id)
                ->where(function ($q) use ($name) {
                    $q->where('ar_name', $name)->orWhere('en_name', $name);
                })->exists();
            if ($exists) {
                $name = mb_substr($name.' #'.$location_id, 0, 191);
            }

            $number = 9000 + (int) $location_id;
            while (CostCenter::where('business_id', $business_id)->where('account_center_number', $number)->exists()) {
                $number++;
            }

            $center = CostCenter::create([
                'business_id' => $business_id,
                'business_location_id' => $location_id,
                'name' => $name,
                'ar_name' => $name,
                'en_name' => $name,
                'account_center_number' => $number,
            ]);
        }

        return $this->costCenters[$key] = $center->id;
    }

    /* ------------------------------------------------------------------ */
    /* Reposting and failures                                              */
    /* ------------------------------------------------------------------ */

    /**
     * Posts the operations and payments of a period that are not posted yet.
     *
     * @return array counters and the first errors
     */
    public function repostRange($business_id, $start_date, $end_date, $only_missing = true)
    {
        $result = ['posted' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];

        $transactions = Transaction::where('business_id', $business_id)
            ->whereIn('type', array_keys(self::POSTABLE))
            ->whereDate('transaction_date', '>=', $start_date)
            ->whereDate('transaction_date', '<=', $end_date)
            ->when($only_missing, function ($q) {
                $q->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))->from('accounting_acc_trans_mappings as m')
                        ->whereColumn('m.transaction_id', 'transactions.id')
                        ->whereNull('m.transaction_payment_id')
                        ->where('m.type', 'like', 'auto\_%');
                });
            })
            ->orderBy('transaction_date')
            ->pluck('id');

        foreach ($transactions as $id) {
            $this->count($result, $this->postTransaction($id), $business_id, $id, null);
        }

        $payments = TransactionPayment::where('business_id', $business_id)
            ->whereNull('parent_id')
            ->whereDate('paid_on', '>=', $start_date)
            ->whereDate('paid_on', '<=', $end_date)
            ->when($only_missing, function ($q) {
                $q->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))->from('accounting_acc_trans_mappings as m')
                        ->whereColumn('m.transaction_payment_id', 'transaction_payments.id')
                        ->where('m.type', 'like', 'auto\_%');
                });
            })
            ->orderBy('paid_on')
            ->pluck('id');

        foreach ($payments as $id) {
            $this->count($result, $this->postPayment($id), $business_id, null, $id);
        }

        return $result;
    }

    /**
     * Retries every logged failure of the business.
     */
    public function retryFailures($business_id)
    {
        $result = ['posted' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];
        $logs = DB::table('accounting_auto_posting_logs')->where('business_id', $business_id)->get();
        foreach ($logs as $log) {
            if (! empty($log->transaction_payment_id)) {
                $status = $this->postPayment($log->transaction_payment_id);
            } else {
                $status = $this->postTransaction($log->transaction_id);
            }
            if ($status == 'removed' || $status == 'skipped') {
                DB::table('accounting_auto_posting_logs')->where('id', $log->id)->delete();
            }
            $this->count($result, $status, $business_id, $log->transaction_id, $log->transaction_payment_id);
        }

        return $result;
    }

    protected function count(array &$result, $status, $business_id, $transaction_id, $payment_id)
    {
        if ($status == 'posted') {
            $result['posted']++;
        } elseif ($status == 'failed') {
            $result['failed']++;
            if (count($result['errors']) < 10) {
                $log = DB::table('accounting_auto_posting_logs')->where('business_id', $business_id)
                    ->when($payment_id, fn ($q) => $q->where('transaction_payment_id', $payment_id),
                        fn ($q) => $q->where('transaction_id', $transaction_id)->whereNull('transaction_payment_id'))
                    ->orderByDesc('id')->first();
                if ($log) {
                    $result['errors'][] = ($log->reference ? $log->reference.': ' : '').$log->message;
                }
            }
        } else {
            $result['skipped']++;
        }
    }

    protected function logFailure($business_id, $transaction_id, $payment_id, $source_type, $reference, \Throwable $e)
    {
        // Rule problems are RuntimeException; database errors (also RuntimeException) are not shown to the user.
        $readable = $e instanceof \RuntimeException && ! ($e instanceof \PDOException);
        if (! $readable) {
            Log::error('Auto posting: '.$e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        }
        $message = $readable ? $e->getMessage() : __('messages.something_went_wrong');

        $this->clearFailures($business_id, $transaction_id, $payment_id);
        DB::table('accounting_auto_posting_logs')->insert([
            'business_id' => $business_id,
            'transaction_id' => $transaction_id,
            'transaction_payment_id' => $payment_id,
            'source_type' => $source_type,
            'reference' => mb_substr((string) $reference, 0, 191),
            'message' => $message,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function clearFailures($business_id, $transaction_id, $payment_id)
    {
        $query = DB::table('accounting_auto_posting_logs')->where('business_id', $business_id);
        if (! empty($payment_id)) {
            $query->where('transaction_payment_id', $payment_id);
        } elseif (! empty($transaction_id)) {
            $query->where('transaction_id', $transaction_id)->whereNull('transaction_payment_id');
        } else {
            return;
        }
        $query->delete();
    }
}
