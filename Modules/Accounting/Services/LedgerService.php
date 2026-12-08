<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Entities\AccountingAuditLog;
use Modules\Accounting\Entities\AccountingPeriodLock;
use Modules\Accounting\Exceptions\PeriodLockedException;

/**
 * Integrity rules of the general ledger, in one place:
 *  - closed periods: no entry line may be created, changed or deleted in a locked month;
 *  - posted documents are cancelled by a reversing entry, never deleted;
 *  - every change is written to the accounting audit log.
 */
class LedgerService
{
    /** @var array business_id => ['YYYY-M' => true] */
    protected static $locks = [];

    /** @var array mapping_id => business_id */
    protected static $mappingBusiness = [];

    /* ------------------------------------------------------------------ */
    /* Closed periods                                                      */
    /* ------------------------------------------------------------------ */

    public static function lockedPeriods($business_id)
    {
        if (! isset(static::$locks[$business_id])) {
            static::$locks[$business_id] = AccountingPeriodLock::where('business_id', $business_id)
                ->get(['lock_year', 'lock_month'])
                ->mapWithKeys(function ($l) {
                    return [$l->lock_year.'-'.(int) $l->lock_month => true];
                })
                ->all();
        }

        return static::$locks[$business_id];
    }

    public static function forgetLocks($business_id = null)
    {
        if ($business_id === null) {
            static::$locks = [];
        } else {
            unset(static::$locks[$business_id]);
        }
    }

    public static function isLocked($business_id, $date)
    {
        if (empty($business_id) || empty($date) || substr((string) $date, 0, 4) === '0000') {
            return false;
        }
        $dt = $date instanceof \DateTimeInterface ? Carbon::instance($date) : Carbon::parse($date);

        return isset(static::lockedPeriods($business_id)[$dt->year.'-'.$dt->month]);
    }

    public static function assertOpen($business_id, $date)
    {
        if (static::isLocked($business_id, $date)) {
            $dt = $date instanceof \DateTimeInterface ? Carbon::instance($date) : Carbon::parse($date);
            throw new PeriodLockedException(__('accounting::lang.period_locked_msg', ['period' => $dt->format('Y-m')]));
        }
    }

    /**
     * Model guard of an entry line (creating / updating / deleting).
     */
    public static function guardLine(AccountingAccountsTransaction $line, $event)
    {
        $business_id = static::lineBusinessId($line);
        if (empty($business_id)) {
            return;
        }
        if ($event != 'creating') {
            static::assertOpen($business_id, $line->getOriginal('operation_date'));
        }
        if ($event != 'deleting') {
            static::assertOpen($business_id, $line->operation_date);
        }
    }

    /**
     * Model guard of an entry header: its date may not move into or out of a closed period.
     */
    public static function guardMapping(AccountingAccTransMapping $mapping, $event)
    {
        if ($event == 'updating' && ! $mapping->isDirty('operation_date')) {
            return;
        }
        if ($event != 'creating') {
            static::assertOpen($mapping->business_id, $mapping->getOriginal('operation_date'));
        }
        if ($event != 'deleting') {
            static::assertOpen($mapping->business_id, $mapping->operation_date);
        }
    }

    protected static function lineBusinessId(AccountingAccountsTransaction $line)
    {
        $mapping_id = $line->acc_trans_mapping_id;
        if (! empty($mapping_id)) {
            if (! array_key_exists($mapping_id, static::$mappingBusiness)) {
                static::$mappingBusiness[$mapping_id] = AccountingAccTransMapping::where('id', $mapping_id)->value('business_id');
            }
            if (! empty(static::$mappingBusiness[$mapping_id])) {
                return static::$mappingBusiness[$mapping_id];
            }
        }

        return AccountingAccount::where('id', $line->accounting_account_id)->value('business_id');
    }

    /* ------------------------------------------------------------------ */
    /* Reversing entries                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * Cancels a posted entry with a reversing entry (same accounts, debit and credit swapped).
     * The original stays in the ledger, linked to its reversal.
     *
     * @param  string|null  $date  date of the reversal; default: today (or the entry's date if later)
     * @return AccountingAccTransMapping the reversing entry
     */
    public static function reverse(AccountingAccTransMapping $mapping, $date = null, $reason = null, $user_id = null)
    {
        if (! empty($mapping->reversed_by_id)) {
            throw new \InvalidArgumentException(__('accounting::lang.entry_already_reversed', ['ref' => $mapping->ref_no]));
        }
        if (! empty($mapping->reversal_of_id)) {
            throw new \InvalidArgumentException(__('accounting::lang.entry_is_reversal', ['ref' => $mapping->ref_no]));
        }

        $user_id = $user_id ?: (auth()->id() ?: $mapping->created_by);
        if (empty($date)) {
            $date = Carbon::now();
            if (! empty($mapping->operation_date) && Carbon::parse($mapping->operation_date)->gt($date)) {
                $date = Carbon::parse($mapping->operation_date);
            }
        }
        $date = Carbon::parse($date)->format('Y-m-d H:i:s');
        static::assertOpen($mapping->business_id, $date);

        return DB::transaction(function () use ($mapping, $date, $reason, $user_id) {
            $lines = AccountingAccountsTransaction::where('acc_trans_mapping_id', $mapping->id)->get();

            $reversal = new AccountingAccTransMapping();
            $reversal->business_id = $mapping->business_id;
            $reversal->ref_no = 'R-'.$mapping->ref_no;
            $reversal->type = $mapping->type;
            $reversal->note = __('accounting::lang.reversal_note', ['ref' => $mapping->ref_no])
                .(! empty($reason) ? ' - '.$reason : '');
            $reversal->created_by = $user_id;
            $reversal->operation_date = $date;
            $reversal->reversal_of_id = $mapping->id;
            $reversal->save();

            foreach ($lines as $line) {
                AccountingAccountsTransaction::create([
                    'acc_trans_mapping_id' => $reversal->id,
                    'accounting_account_id' => $line->accounting_account_id,
                    'type' => $line->type == 'debit' ? 'credit' : 'debit',
                    'amount' => $line->amount,
                    'sub_type' => $line->sub_type,
                    'map_type' => $line->map_type,
                    'cost_center_id' => $line->cost_center_id,
                    'currency_id' => $line->currency_id,
                    'exchange_rate' => $line->exchange_rate,
                    'note' => $line->note,
                    'created_by' => $user_id,
                    'operation_date' => $date,
                ]);
            }

            $mapping->reversed_by_id = $reversal->id;
            $mapping->reversed_at = Carbon::now();
            $mapping->save();

            static::audit($mapping->business_id, 'reversed', 'entry', $mapping->id, $mapping->ref_no,
                __('accounting::lang.audit_reversed_desc', ['ref' => $mapping->ref_no, 'rev' => $reversal->ref_no]).(! empty($reason) ? ' - '.$reason : ''),
                static::snapshot($mapping), ['reversal_id' => $reversal->id, 'reversal_ref' => $reversal->ref_no, 'date' => $date]);

            return $reversal;
        });
    }

    /**
     * Reverses a document for a controller "delete" action and returns the json-style result.
     */
    public static function reverseResponse(AccountingAccTransMapping $mapping, $reason = null)
    {
        try {
            $reversal = static::reverse($mapping, null, $reason);
        } catch (\InvalidArgumentException|PeriodLockedException $e) {
            return ['success' => 0, 'msg' => $e->getMessage()];
        }

        return [
            'success' => 1,
            'msg' => __('accounting::lang.entry_reversed_success', ['ref' => $reversal->ref_no]),
        ];
    }

    /**
     * Message to show for an exception caught in a controller: closed period and validation messages
     * are readable, anything else stays generic.
     */
    public static function userMessage(\Throwable $e)
    {
        if ($e instanceof PeriodLockedException || $e instanceof \InvalidArgumentException) {
            return $e->getMessage();
        }

        return __('messages.something_went_wrong');
    }

    /**
     * Reference with its reversal state, for lists (html).
     */
    public static function refWithState($row)
    {
        $html = e($row->ref_no);
        if (! empty($row->reversed_by_id)) {
            $html .= ' <span class="label label-default">'.e(__('accounting::lang.state_reversed')).'</span>';
        } elseif (! empty($row->reversal_of_id)) {
            $html .= ' <span class="label label-warning">'.e(__('accounting::lang.state_reversal')).'</span>';
        }

        return $html;
    }

    /**
     * Removes an automatic entry whose source operation changed or was deleted. In an open period it is
     * replaced (deleted and logged); in a closed period it is reversed in the current period instead.
     *
     * @return string deleted | reversed
     */
    public static function removeAutoEntry(AccountingAccTransMapping $mapping, $reason = 'replaced')
    {
        if (static::isLocked($mapping->business_id, $mapping->operation_date)) {
            static::reverse($mapping, Carbon::now(), __('accounting::lang.auto_entry_reversed_reason'));
            // The source no longer owns the original: it is settled by its reversal
            $mapping->transaction_id = null;
            $mapping->transaction_payment_id = null;
            $mapping->save();

            return 'reversed';
        }

        $snapshot = static::snapshot($mapping);
        AccountingAccountsTransaction::where('acc_trans_mapping_id', $mapping->id)->delete();
        $mapping->delete();
        static::audit($mapping->business_id, $reason == 'deleted' ? 'deleted' : 'replaced', 'auto_entry', $mapping->id, $mapping->ref_no,
            __('accounting::lang.audit_auto_'.($reason == 'deleted' ? 'deleted' : 'replaced').'_desc', ['ref' => $mapping->ref_no]),
            $snapshot, null);

        return 'deleted';
    }

    /* ------------------------------------------------------------------ */
    /* Audit log                                                           */
    /* ------------------------------------------------------------------ */

    public static function audit($business_id, $action, $entity, $entity_id = null, $ref_no = null, $description = null, $old = null, $new = null)
    {
        try {
            $request = app()->runningInConsole() ? null : request();
            AccountingAuditLog::create([
                'business_id' => $business_id,
                'user_id' => auth()->id(),
                'action' => $action,
                'entity' => $entity,
                'entity_id' => $entity_id,
                'ref_no' => $ref_no !== null ? mb_substr((string) $ref_no, 0, 191) : null,
                'description' => $description,
                'old_values' => $old,
                'new_values' => $new,
                'ip_address' => $request ? $request->ip() : null,
                'created_at' => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            \Log::error('Accounting audit log: '.$e->getMessage());
        }
    }

    /**
     * Readable copy of an entry and its lines, kept in the audit log.
     */
    public static function snapshot(AccountingAccTransMapping $mapping, $lines = null)
    {
        $lines = $lines ?: AccountingAccountsTransaction::where('acc_trans_mapping_id', $mapping->id)->get();
        $accounts = AccountingAccount::whereIn('id', $lines->pluck('accounting_account_id')->unique())
            ->get(['id', 'name', 'gl_code'])->keyBy('id');

        return [
            'ref_no' => $mapping->ref_no,
            'type' => $mapping->type,
            'operation_date' => (string) $mapping->operation_date,
            'note' => $mapping->note,
            'lines' => $lines->map(function ($l) use ($accounts) {
                $a = $accounts->get($l->accounting_account_id);

                return [
                    'account' => $a ? $a->gl_code.' - '.$a->name : $l->accounting_account_id,
                    'type' => $l->type,
                    'amount' => round((float) $l->amount, 4),
                    'cost_center_id' => $l->cost_center_id,
                ];
            })->values()->all(),
        ];
    }
}
