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

    /**
     * Name of the equity account that receives the opposite side of every opening balance.
     */
    const OPENING_BALANCE_EQUITY_NAME = 'أرصدة افتتاحية';

    /**
     * Marker stored in map_type on the automatic counter line of an opening balance.
     */
    const OPENING_BALANCE_COUNTER = 'opening_balance_equity';

    /**
     * Returns the id of the business's "opening balance equity" account, creating it if missing.
     *
     * @throws \RuntimeException when the business has no equity account to attach it to
     */
    public function openingBalanceEquityAccountId($business_id, $user_id)
    {
        $settings = $this->getAccountingSettings($business_id);

        if (! empty($settings['opening_balance_equity_account_id'])) {
            $exists = AccountingAccount::where('business_id', $business_id)
                ->where('id', $settings['opening_balance_equity_account_id'])
                ->exists();
            if ($exists) {
                return (int) $settings['opening_balance_equity_account_id'];
            }
        }

        $account = AccountingAccount::where('business_id', $business_id)
            ->where('account_primary_type', 'equity')
            ->where('name', self::OPENING_BALANCE_EQUITY_NAME)
            ->first();

        if (empty($account)) {
            $parent = AccountingAccount::where('business_id', $business_id)
                ->where('account_primary_type', 'equity')
                ->where('gl_code', '31')
                ->first();
            if (empty($parent)) {
                $parent = AccountingAccount::where('business_id', $business_id)
                    ->where('account_primary_type', 'equity')
                    ->whereNull('parent_account_id')
                    ->orderBy('gl_code')
                    ->first();
            }
            if (empty($parent)) {
                throw new \RuntimeException(__('accounting::lang.opening_balance_equity_missing'));
            }

            $account = AccountingAccount::create([
                'name' => self::OPENING_BALANCE_EQUITY_NAME,
                'business_id' => $business_id,
                'account_primary_type' => 'equity',
                'account_sub_type_id' => $parent->account_sub_type_id,
                'detail_type_id' => $parent->detail_type_id,
                'parent_account_id' => $parent->id,
                'gl_code' => self::nextChildGlCode($parent),
                'status' => 'active',
                'created_by' => $user_id,
            ]);
        }

        $settings['opening_balance_equity_account_id'] = $account->id;
        Business::where('id', $business_id)->update(['accounting_settings' => json_encode($settings)]);

        return (int) $account->id;
    }

    /**
     * Default date for opening balances: start of the current financial year.
     */
    public function openingBalanceDate($business_id)
    {
        $start = request()->session()->get('financial_year.start');
        if (empty($start)) {
            $fy = (new \App\Utils\BusinessUtil())->getCurrentFinancialYear($business_id);
            $start = $fy['start'];
        }

        return Carbon::parse($start)->format('Y-m-d 00:00:00');
    }

    /**
     * Validates that an account belongs to the business and can receive postings (no child accounts).
     *
     * @throws \InvalidArgumentException
     */
    public function assertPostableAccount($business_id, $account_id)
    {
        $account = AccountingAccount::where('business_id', $business_id)->where('id', $account_id)->first();
        if (empty($account)) {
            throw new \InvalidArgumentException(__('accounting::lang.account_not_found_in_business'));
        }
        if (AccountingAccount::where('parent_account_id', $account->id)->exists()) {
            throw new \InvalidArgumentException(__('accounting::lang.parent_account_not_postable'));
        }

        return $account;
    }

    /**
     * Records an opening balance as one balanced document: the account line plus an automatic
     * opposite line on the opening balance equity account.
     *
     * @return AccountingAccountsTransaction the account line
     *
     * @throws \InvalidArgumentException|\RuntimeException
     */
    public function createOpeningBalance($business_id, $account_id, $type, $amount, $user_id, $operation_date = null)
    {
        $amount = (float) $amount;
        if (! in_array($type, ['debit', 'credit']) || $amount <= 0) {
            throw new \InvalidArgumentException(__('accounting::lang.invalid_opening_balance'));
        }

        $this->assertPostableAccount($business_id, $account_id);
        $equity_id = $this->openingBalanceEquityAccountId($business_id, $user_id);
        if ((int) $account_id === $equity_id) {
            throw new \InvalidArgumentException(__('accounting::lang.opening_balance_on_equity_account'));
        }

        $operation_date = $operation_date ?: $this->openingBalanceDate($business_id);

        $ref_count = $this->setAndGetReferenceCount('opening_balance', $business_id);
        $mapping = new \Modules\Accounting\Entities\AccountingAccTransMapping();
        $mapping->business_id = $business_id;
        $mapping->ref_no = $this->generateReferenceNumber('opening_balance', $ref_count, $business_id, 'OB');
        $mapping->type = 'opening_balance';
        $mapping->created_by = $user_id;
        $mapping->operation_date = $operation_date;
        $mapping->save();

        $line = AccountingAccountsTransaction::create([
            'accounting_account_id' => $account_id,
            'acc_trans_mapping_id' => $mapping->id,
            'amount' => $amount,
            'type' => $type,
            'sub_type' => 'opening_balance',
            'created_by' => $user_id,
            'operation_date' => $operation_date,
        ]);

        AccountingAccountsTransaction::create([
            'accounting_account_id' => $equity_id,
            'acc_trans_mapping_id' => $mapping->id,
            'amount' => $amount,
            'type' => $type == 'debit' ? 'credit' : 'debit',
            'sub_type' => 'opening_balance',
            'map_type' => self::OPENING_BALANCE_COUNTER,
            'created_by' => $user_id,
            'operation_date' => $operation_date,
        ]);

        \Modules\Accounting\Entities\OpeningBalance::create([
            'year' => Carbon::parse($operation_date)->format('Y-m-d'),
            'business_id' => $business_id,
            'type' => $type == 'debit' ? 'debtor' : 'creditor',
            'acc_transaction_id' => $line->id,
            'created_by' => $user_id,
        ]);

        return $line;
    }

    /**
     * Finds an opening balance line (not its counter line) that belongs to the business.
     */
    public function findOpeningBalanceLine($business_id, $line_id)
    {
        return AccountingAccountsTransaction::where('accounting_accounts_transactions.id', $line_id)
            ->where('sub_type', 'opening_balance')
            ->where(function ($q) {
                $q->whereNull('map_type')->orWhere('map_type', '!=', self::OPENING_BALANCE_COUNTER);
            })
            ->whereHas('account', function ($q) use ($business_id) {
                $q->where('business_id', $business_id);
            })
            ->first();
    }

    /**
     * Cancels an opening balance (its line and automatic counter line) with a reversing entry.
     * The reversal keeps the opening balance sub type, so both sit in the opening column of reports.
     *
     * @return \Modules\Accounting\Entities\AccountingAccTransMapping|false the reversing entry
     */
    public function deleteOpeningBalance($business_id, $line_id)
    {
        $line = $this->findOpeningBalanceLine($business_id, $line_id);
        if (empty($line)) {
            return false;
        }

        $mapping = null;
        if (! empty($line->acc_trans_mapping_id)) {
            $mapping = \Modules\Accounting\Entities\AccountingAccTransMapping::where('business_id', $business_id)
                ->where('id', $line->acc_trans_mapping_id)
                ->where('type', 'opening_balance')
                ->first();
        }
        if (empty($mapping)) {
            // Old single line without a document: give it one so it can be reversed
            $mapping = new \Modules\Accounting\Entities\AccountingAccTransMapping();
            $mapping->business_id = $business_id;
            $mapping->ref_no = 'OB-'.$line->id;
            $mapping->type = 'opening_balance';
            $mapping->created_by = $line->created_by;
            $mapping->operation_date = $line->operation_date;
            $mapping->save();
            $line->acc_trans_mapping_id = $mapping->id;
            $line->saveQuietly();
        }

        // Reversal dated like the original when that period is open, else today
        $date = \Modules\Accounting\Services\LedgerService::isLocked($business_id, $mapping->operation_date) ? null : $mapping->operation_date;

        return \Modules\Accounting\Services\LedgerService::reverse($mapping, $date);
    }

    /**
     * Updates an opening balance: replaces it with a new balanced document.
     */
    public function updateOpeningBalance($business_id, $line_id, $account_id, $type, $amount, $user_id)
    {
        $line = $this->findOpeningBalanceLine($business_id, $line_id);
        if (empty($line)) {
            throw new \InvalidArgumentException(__('accounting::lang.opening_balance_not_found'));
        }
        $operation_date = $line->operation_date && substr($line->operation_date, 0, 4) !== '0000'
            ? $line->operation_date : null;

        $this->deleteOpeningBalance($business_id, $line_id);

        return $this->createOpeningBalance($business_id, $account_id, $type, $amount, $user_id, $operation_date);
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
        // The default (walk-in) customer also gets a ledger: cash sales are posted to it
        if (empty($contact) || empty($contact->business_id) || $contact->type === 'lead') {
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

    /**
     * Creates the missing customer / supplier ledgers of all contacts of a business.
     *
     * @return int number of contacts processed
     */
    public static function createMissingContactLedgers($business_id)
    {
        $contacts = \App\Contact::where('business_id', $business_id)
            ->where('type', '!=', 'lead')
            ->where(function ($q) {
                $q->where(function ($q) {
                    $q->whereIn('type', ['customer', 'both'])->whereNull('accounting_account_id');
                })->orWhere(function ($q) {
                    $q->whereIn('type', ['supplier', 'both'])->whereNull('supplier_accounting_account_id');
                });
            })
            ->get();

        foreach ($contacts as $contact) {
            self::createContactLedger($contact);
        }

        return $contacts->count();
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

    /**
     * Adds one account of the standard chart to a business that does not have it yet (an account added to
     * the standard chart after the business chart was created). Its parent must exist.
     *
     * @return int|null account id
     */
    public static function createDefaultChartAccount($business_id, $code, $user_id)
    {
        $existing = AccountingAccount::where('business_id', $business_id)->where('gl_code', $code)->value('id');
        if (! empty($existing)) {
            return $existing;
        }
        $row = collect(require __DIR__.'/../Data/default_chart.php')->first(fn ($r) => $r[0] === $code);
        if (empty($row)) {
            return null;
        }
        $parent = AccountingAccount::where('business_id', $business_id)->where('gl_code', $row[4])->first();
        if (empty($parent)) {
            return null;
        }
        $subTypeIds = AccountingAccountType::where('account_type', 'sub_type')
            ->whereNull('business_id')
            ->pluck('id', 'name');

        return AccountingAccount::create([
            'name' => $row[1],
            'gl_code' => $code,
            'business_id' => $business_id,
            'account_primary_type' => $row[5],
            'account_sub_type_id' => self::defaultChartSubTypeId($code, $row[5], $subTypeIds) ?: $parent->account_sub_type_id,
            'detail_type_id' => null,
            'parent_account_id' => $parent->id,
            'description' => $row[2],
            'status' => 'active',
            'created_by' => $user_id,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ])->id;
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


    /**
     * Imports the default automatic posting rules. The rules apply to all branches: one invoice
     * rule per operation type and one payment rule per payment method. Rules are created inactive
     * and without lines; activating a rule fills it with the default accounts.
     * Old style rules (per branch / payment status / method) that have no lines are removed.
     *
     * @return int number of rules created
     */
    public function deflute_auto_migration($request = null)
    {
        $user_id = request()->session()->get('user.id');
        $business_id = request()->session()->get('user.business_id');

        AccountingMappingSettingAutoMigration::where('business_id', $business_id)
            ->where(function ($q) {
                $q->whereNull('payment_status')->orWhere('payment_status', '!=', AutoPostingEngine::RULE_KIND_ALL);
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('accounting_acc_trans_mapping_setting_auto_migrations as l')
                    ->whereColumn('l.mapping_setting_id', 'accounting_mapping_setting_auto_migrations.id');
            })
            ->delete();

        $rules = [];
        foreach (array_keys(AutoPostingEngine::DEFAULT_LINES) as $type) {
            $rules[] = ['type' => $type, 'method' => null];
        }
        foreach ($this->autoPostingPaymentMethods($business_id) as $method) {
            $rules[] = ['type' => AutoPostingEngine::PAYMENT_TYPE, 'method' => $method];
        }

        $created = 0;
        foreach ($rules as $rule) {
            $exists = AccountingMappingSettingAutoMigration::where('business_id', $business_id)
                ->whereNull('location_id')
                ->where('type', $rule['type'])
                ->where('payment_status', AutoPostingEngine::RULE_KIND_ALL)
                ->where(function ($q) use ($rule) {
                    $rule['method'] === null ? $q->whereNull('method') : $q->where('method', $rule['method']);
                })
                ->exists();
            if ($exists) {
                continue;
            }

            AccountingMappingSettingAutoMigration::create([
                'name' => AutoPostingEngine::RULE_NAMES[$rule['type']],
                'type' => $rule['type'],
                'location_id' => null,
                'status' => 'final',
                'payment_status' => AutoPostingEngine::RULE_KIND_ALL,
                'method' => $rule['method'],
                'created_by' => $user_id,
                'business_id' => $business_id,
                'active' => false,
            ]);
            $created++;
        }

        // Customers and suppliers created before the ledgers existed get their accounts now
        self::createMissingContactLedgers($business_id);

        return $created;
    }

    /**
     * Payment methods enabled in at least one branch of the business (without "advance").
     */
    public function autoPostingPaymentMethods($business_id)
    {
        $methods = ['cash', 'card', 'cheque', 'bank_transfer', 'other'];
        $locations = DB::table('business_locations')->where('business_id', $business_id)->pluck('default_payment_accounts');
        foreach ($locations as $settings) {
            foreach ((array) json_decode((string) $settings, true) as $method => $config) {
                if (str_starts_with($method, 'custom_pay_') && ! empty($config['is_enabled']) && ! in_array($method, $methods)) {
                    $methods[] = $method;
                }
            }
        }
        sort($methods);

        return $methods;
    }
}
