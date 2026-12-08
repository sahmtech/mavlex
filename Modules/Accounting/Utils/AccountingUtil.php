<?php

namespace Modules\Accounting\Utils;

use App\Business;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\Util;
use Carbon\Carbon;
use DB;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\AccountingAccountType;
use Modules\Accounting\Entities\AccountingMappingSettingAutoMigration;

class AccountingUtil extends Util
{
    public function balanceFormula(
        $accounting_accounts_alias = 'accounting_accounts',
        $accounting_account_transaction_alias = 'AAT'
    ) {
        return "SUM( IF(
            ($accounting_accounts_alias.account_primary_type='asset' AND $accounting_account_transaction_alias.type='debit')
            OR ($accounting_accounts_alias.account_primary_type IN ('expense','expenses','cost_goods_sold') AND $accounting_account_transaction_alias.type='debit')
            OR ($accounting_accounts_alias.account_primary_type='income' AND $accounting_account_transaction_alias.type='credit')
            OR ($accounting_accounts_alias.account_primary_type='equity' AND $accounting_account_transaction_alias.type='credit')
            OR ($accounting_accounts_alias.account_primary_type='liability' AND $accounting_account_transaction_alias.type='credit'), 
            amount, -1*amount)) as balance";
    }

    public function getAccountingSettings($business_id)
    {
        $accounting_settings = Business::where('id', $business_id)
            ->value('accounting_settings');

        $accounting_settings = !empty($accounting_settings) ? json_decode($accounting_settings, true) : [];

        return $accounting_settings;
    }

    public function getAgeingReport($business_id, $type, $group_by, $location_id = null)
    {
        $today = \Carbon::now()->format('Y-m-d');
        $query = Transaction::where('transactions.business_id', $business_id);

        if ($type == 'sell') {
            $query->where('transactions.type', 'sell')
                ->where('transactions.status', 'final');
        } elseif ($type == 'purchase') {
            $query->where('transactions.type', 'purchase')
                ->where('transactions.status', 'received');
        }

        if (!empty($location_id)) {
            $query->where('transactions.location_id', $location_id);
        }

        $dues = $query->whereNotNull('transactions.pay_term_number')
            ->whereIn('transactions.payment_status', ['partial', 'due'])
            ->join('contacts as c', 'c.id', '=', 'transactions.contact_id')
            ->select(
                DB::raw(
                    'DATEDIFF(
                            "' . $today . '", 
                            IF(
                                transactions.pay_term_type="days",
                                DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY),
                                DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH)
                            )
                        ) as diff'
                ),
                DB::raw('SUM(transactions.final_total - 
                        (SELECT COALESCE(SUM(IF(tp.is_return = 1, -1*tp.amount, tp.amount)), 0) 
                        FROM transaction_payments as tp WHERE tp.transaction_id = transactions.id) )  
                        as total_due'),

                'c.name as contact_name',
                'transactions.contact_id',
                'transactions.invoice_no',
                'transactions.ref_no',
                'transactions.transaction_date',
                DB::raw('IF(
                        transactions.pay_term_type="days",
                        DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY),
                        DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH)
                    ) as due_date')
            )
            ->groupBy('transactions.id')
            ->get();

        $report_details = [];
        if ($group_by == 'contact') {
            foreach ($dues as $due) {
                if (!isset($report_details[$due->contact_id])) {
                    $report_details[$due->contact_id] = [
                        'name' => $due->contact_name,
                        '<1' => 0,
                        '1_30' => 0,
                        '31_60' => 0,
                        '61_90' => 0,
                        '>90' => 0,
                        'total_due' => 0,
                    ];
                }

                if ($due->diff < 1) {
                    $report_details[$due->contact_id]['<1'] += $due->total_due;
                } elseif ($due->diff >= 1 && $due->diff <= 30) {
                    $report_details[$due->contact_id]['1_30'] += $due->total_due;
                } elseif ($due->diff >= 31 && $due->diff <= 60) {
                    $report_details[$due->contact_id]['31_60'] += $due->total_due;
                } elseif ($due->diff >= 61 && $due->diff <= 90) {
                    $report_details[$due->contact_id]['61_90'] += $due->total_due;
                } elseif ($due->diff > 90) {
                    $report_details[$due->contact_id]['>90'] += $due->total_due;
                }

                $report_details[$due->contact_id]['total_due'] += $due->total_due;
            }
        } elseif ($group_by == 'due_date') {
            $report_details = [
                'current' => [],
                '1_30' => [],
                '31_60' => [],
                '61_90' => [],
                '>90' => [],
            ];
            foreach ($dues as $due) {
                $temp_array = [
                    'transaction_date' => $this->format_date($due->transaction_date),
                    'due_date' => $this->format_date($due->due_date),
                    'ref_no' => $due->ref_no,
                    'invoice_no' => $due->invoice_no,
                    'contact_name' => $due->contact_name,
                    'due' => $due->total_due,
                ];
                if ($due->diff < 1) {
                    $report_details['current'][] = $temp_array;
                } elseif ($due->diff >= 1 && $due->diff <= 30) {
                    $report_details['1_30'][] = $temp_array;
                } elseif ($due->diff >= 31 && $due->diff <= 60) {
                    $report_details['31_60'][] = $temp_array;
                } elseif ($due->diff >= 61 && $due->diff <= 90) {
                    $report_details['61_90'][] = $temp_array;
                } elseif ($due->diff > 90) {
                    $report_details['>90'][] = $temp_array;
                }
            }
        }

        return $report_details;
    }

    /**
     * Function to delete a mapping
     */
    public function deleteMap($transaction_id, $transaction_payment_id)
    {
        AccountingAccountsTransaction::where('transaction_id', $transaction_id)
            ->whereIn('map_type', ['payment_account', 'deposit_to'])
            ->where('transaction_payment_id', $transaction_payment_id)
            ->delete();
    }

    /**
     * Function to save a mapping
     */
    public function saveMap($type, $id, $user_id, $business_id, $deposit_to, $payment_account)
    {
        if ($type == 'sell') {
            $transaction = Transaction::where('business_id', $business_id)->where('id', $id)->firstorFail();

            //$payment_account will increase = sales = credit
            $payment_data = [
                'accounting_account_id' => $payment_account,
                'transaction_id' => $id,
                'transaction_payment_id' => null,
                'amount' => $transaction->final_total,
                'type' => 'credit',
                'sub_type' => $type,
                'map_type' => 'payment_account',
                'created_by' => $user_id,
                'operation_date' => \Carbon::now(),
            ];

            //Deposit to will increase = debit
            $deposit_data = [
                'accounting_account_id' => $deposit_to,
                'transaction_id' => $id,
                'transaction_payment_id' => null,
                'amount' => $transaction->final_total,
                'type' => 'debit',
                'sub_type' => $type,
                'map_type' => 'deposit_to',
                'created_by' => $user_id,
                'operation_date' => \Carbon::now(),
            ];
        } elseif (in_array($type, ['purchase_payment', 'sell_payment'])) {
            $transaction_payment = TransactionPayment::where('id', $id)->where('business_id', $business_id)
                ->firstorFail();

            //$payment_account will increase = sales = credit
            $payment_data = [
                'accounting_account_id' => $payment_account,
                'transaction_id' => null,
                'transaction_payment_id' => $id,
                'amount' => $transaction_payment->amount,
                'type' => 'credit',
                'sub_type' => $type,
                'map_type' => 'payment_account',
                'created_by' => $user_id,
                'operation_date' => \Carbon::now(),
            ];

            //Deposit to will increase = debit
            $deposit_data = [
                'accounting_account_id' => $deposit_to,
                'transaction_id' => null,
                'transaction_payment_id' => $id,
                'amount' => $transaction_payment->amount,
                'type' => 'debit',
                'sub_type' => $type,
                'map_type' => 'deposit_to',
                'created_by' => $user_id,
                'operation_date' => \Carbon::now(),
            ];
        } elseif ($type == 'purchase') {
            $transaction = Transaction::where('business_id', $business_id)->where('id', $id)->firstorFail();

            //$payment_account will increase = sales = credit
            $payment_data = [
                'accounting_account_id' => $payment_account,
                'transaction_id' => $id,
                'transaction_payment_id' => null,
                'amount' => $transaction->final_total,
                'type' => 'credit',
                'sub_type' => $type,
                'map_type' => 'payment_account',
                'created_by' => $user_id,
                'operation_date' => \Carbon::now(),
            ];

            //Deposit to will increase = debit
            $deposit_data = [
                'accounting_account_id' => $deposit_to,
                'transaction_id' => $id,
                'transaction_payment_id' => null,
                'amount' => $transaction->final_total,
                'type' => 'debit',
                'sub_type' => $type,
                'map_type' => 'deposit_to',
                'created_by' => $user_id,
                'operation_date' => \Carbon::now(),
            ];
        } elseif ($type == 'expense') {
            $transaction = Transaction::where('business_id', $business_id)->where('id', $id)->firstorFail();
            $payment_data = [
                'accounting_account_id' => $payment_account,
                'transaction_id' => $id,
                'transaction_payment_id' => null,
                'amount' => $transaction->final_total,
                'type' => 'credit',
                'sub_type' => $type,
                'map_type' => 'payment_account',
                'created_by' => $user_id,
                'operation_date' => \Carbon::now(),
            ];

            $deposit_data = [
                'accounting_account_id' => $deposit_to,
                'transaction_id' => $id,
                'transaction_payment_id' => null,
                'amount' => $transaction->final_total,
                'type' => 'debit',
                'sub_type' => $type,
                'map_type' => 'deposit_to',
                'created_by' => $user_id,
                'operation_date' => \Carbon::now(),
            ];
        }

        AccountingAccountsTransaction::updateOrCreateMapTransaction($payment_data);
        AccountingAccountsTransaction::updateOrCreateMapTransaction($deposit_data);
    }

    public static function next_GLC($parent_account_id, $business_id)
    {
        $parent = AccountingAccount::where('business_id', $business_id)
            ->where('id', $parent_account_id)
            ->first();

        if (empty($parent)) {
            $parent = AccountingAccount::find($parent_account_id);
        }

        if (empty($parent)) {
            return null;
        }

        return self::nextChildGlCode($parent);
    }

    public static function formatNextChildGlCode($parentCode, $maxSuffix = null)
    {
        $next = ((int) $maxSuffix) + 1;
        $width = max(2, strlen((string) $next));

        return $parentCode.str_pad((string) $next, $width, '0', STR_PAD_LEFT);
    }

    public static function nextChildGlCode(AccountingAccount $parent)
    {
        $parentCode = (string) $parent->gl_code;
        $maxSuffix = null;

        $codes = AccountingAccount::where('business_id', $parent->business_id)
            ->where('parent_account_id', $parent->id)
            ->pluck('gl_code');

        foreach ($codes as $code) {
            $code = (string) $code;
            if (! str_starts_with($code, $parentCode) || strlen($code) <= strlen($parentCode)) {
                continue;
            }

            $suffix = (int) substr($code, strlen($parentCode));
            $maxSuffix = $maxSuffix === null ? $suffix : max($maxSuffix, $suffix);
        }

        return self::formatNextChildGlCode($parentCode, $maxSuffix);
    }

    public static function createContactLedger($contact)
    {
        if (empty($contact) || empty($contact->business_id) || $contact->type === 'lead' || ! empty($contact->is_default)) {
            return;
        }

        $name = self::contactLedgerName($contact);
        if ($name === '') {
            return;
        }

        DB::transaction(function () use ($contact, $name) {
            if (in_array($contact->type, ['customer', 'both'], true) && empty($contact->accounting_account_id)) {
                $account = self::createChildLedger($contact, '11301', $name);
                if (! empty($account)) {
                    $contact->accounting_account_id = $account->id;
                }
            }

            if (in_array($contact->type, ['supplier', 'both'], true) && empty($contact->supplier_accounting_account_id)) {
                $account = self::createChildLedger($contact, '21101', $name);
                if (! empty($account)) {
                    $contact->supplier_accounting_account_id = $account->id;
                }
            }

            if ($contact->isDirty(['accounting_account_id', 'supplier_accounting_account_id'])) {
                $contact->saveQuietly();
            }
        });
    }

    public static function syncContactLedgerName($contact)
    {
        if (empty($contact) || ! $contact->wasChanged(['name', 'supplier_business_name', 'first_name', 'middle_name', 'last_name', 'prefix'])) {
            return;
        }

        $name = self::contactLedgerName($contact);
        if ($name === '') {
            return;
        }

        foreach (['accounting_account_id', 'supplier_accounting_account_id'] as $column) {
            if (empty($contact->{$column})) {
                continue;
            }

            AccountingAccount::where('business_id', $contact->business_id)
                ->where('id', $contact->{$column})
                ->update(['name' => $name]);
        }
    }

    private static function contactLedgerName($contact)
    {
        $name = trim(implode(' ', array_filter([
            $contact->supplier_business_name ?? null,
            $contact->name ?? null,
        ])));

        if ($name === '') {
            $name = trim((string) ($contact->full_name ?? ''));
        }

        return mb_substr($name, 0, 255);
    }

    private static function createChildLedger($contact, $parentGlCode, $name)
    {
        $parent = AccountingAccount::where('business_id', $contact->business_id)
            ->where('gl_code', $parentGlCode)
            ->lockForUpdate()
            ->first();

        if (empty($parent)) {
            return null;
        }

        return AccountingAccount::create([
            'name' => $name,
            'gl_code' => self::nextChildGlCode($parent),
            'business_id' => $contact->business_id,
            'account_primary_type' => $parent->account_primary_type,
            'account_sub_type_id' => $parent->account_sub_type_id,
            'detail_type_id' => $parent->detail_type_id,
            'parent_account_id' => $parent->id,
            'description' => $contact->contact_id,
            'status' => 'active',
            'created_by' => $contact->created_by ?: auth()->id(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    }

    public static function createDefaultChart($business_id, $user_id)
    {
        $rows = require __DIR__.'/../Data/default_chart.php';
        $subTypeIds = AccountingAccountType::where('account_type', 'sub_type')
            ->whereNull('business_id')
            ->pluck('id', 'name');
        $now = Carbon::now();
        $idsByCode = [];

        foreach ($rows as $row) {
            $code = $row[0];
            $nameAr = $row[1];
            $nameEn = $row[2];
            $parent = $row[4];
            $primary = $row[5];
            $parentId = $parent !== '' ? ($idsByCode[$parent] ?? null) : null;

            $account = AccountingAccount::create([
                'name' => $nameAr,
                'gl_code' => $code,
                'business_id' => $business_id,
                'account_primary_type' => $primary,
                'account_sub_type_id' => self::defaultChartSubTypeId($code, $primary, $subTypeIds),
                'detail_type_id' => null,
                'parent_account_id' => $parentId,
                'description' => $nameEn,
                'status' => 'active',
                'created_by' => $user_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $idsByCode[$code] = $account->id;
        }
    }

    private static function defaultChartSubTypeId($code, $primary, $subTypeIds)
    {
        $name = null;

        if ($primary === 'asset') {
            if (str_starts_with($code, '111') || str_starts_with($code, '112')) {
                $name = 'cash_and_cash_equivalents';
            } elseif (str_starts_with($code, '121')) {
                $name = 'fixed_assets';
            } elseif (str_starts_with($code, '12')) {
                $name = 'non_current_assets';
            } else {
                $name = 'current_assets';
            }
        } elseif ($primary === 'liability') {
            if (str_starts_with($code, '211')) {
                $name = 'accounts_payable';
            } elseif (str_starts_with($code, '22')) {
                $name = 'non_current_liabilities';
            } else {
                $name = 'current_liabilities';
            }
        } elseif ($primary === 'equity') {
            $name = 'owners_equity';
        } elseif ($primary === 'income') {
            $name = str_starts_with($code, '43') ? 'other_income' : 'income';
        } elseif ($primary === 'expenses') {
            if (str_starts_with($code, '51')) {
                $name = 'cost_of_sale';
            } elseif (str_starts_with($code, '55') || str_starts_with($code, '56')) {
                $name = 'other_expense';
            } else {
                $name = 'expenses';
            }
        }

        return $name ? ($subTypeIds[$name] ?? null) : null;
    }


    public function deflute_auto_migration($request)
    {
        $user_id = request()->session()->get('user.id');
        $business_id = request()->session()->get('user.business_id');
        $names = [
            'sales_bill',
            'sell_return_bill',
            'opening_stock',
            'purchase_bill',
            'purchase_return_bill',
            'expens_bill',
            // 'sell_transfer',
            // 'purchase_transfer',
            'payroll',

        ];
        $types = [
            'sell',
            'sell_return',
            'opening_stock',
            'purchase',
            'purchase_return',
            'expense',
            // 'sell_transfer',
            // 'purchase_transfer',
            'payroll',

        ];
        $payment_status = [
            'paid',
            'due',
            'partial',
        ];

        $methods = [
            'cash',
            'card',
            'bank_transfer',
            'cheque',
        ];

       
        foreach ($types as $key => $value) {
            foreach ($payment_status as $paymentStatus) {

                if ($paymentStatus == 'due') {
                    AccountingMappingSettingAutoMigration::create([
                        'name' => $names[$key],
                        'type' => $value,
                        'location_id' => $request->input('business_location_id'),
                        'status' => 'final',
                        'payment_status' => $paymentStatus,
                        'method' => 'other',
                        'created_by' => $user_id,
                        'business_id' => $business_id,
                        'active' => false,
                    ]);
                } else {
                    foreach ($methods as $method) {
                        AccountingMappingSettingAutoMigration::create([
                            'name' => $names[$key],
                            'type' => $value,
                            'location_id' => $request->input('business_location_id'),
                            'status' => 'final',
                            'payment_status' => $paymentStatus,
                            'method' => $method,
                            'created_by' => $user_id,
                            'business_id' => $business_id,
                            'active' => false,
                        ]);
                    }
                }
            }
        }
        AccountingMappingSettingAutoMigration::create([
            'name' => 'purchase_transfer',
            'type' => 'purchase_transfer',
            'location_id' => $request->input('business_location_id'),
            'status' => 'received',
            'payment_status' => 'paid',
            'method' => 'other',
            'created_by' => $user_id,
            'business_id' => $business_id,
            'active' => false,
        ]);
        AccountingMappingSettingAutoMigration::create([
            'name' => 'sell_transfer',
            'type' => 'sell_transfer',
            'location_id' => $request->input('business_location_id'),
            'status' => 'final',
            'payment_status' => 'paid',
            'method' => 'other',
            'created_by' => $user_id,
            'business_id' => $business_id,
            'active' => false,
        ]);
    }
}
