<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccount;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Entities\FixedAsset;
use Modules\Accounting\Entities\FixedAssetDepreciation;
use Modules\Accounting\Utils\AccountingUtil;

/**
 * Fixed assets: acquisition entry, straight-line monthly depreciation and disposal.
 *
 * Depreciation starts in the acquisition month; every month is (cost - salvage) / life rounded to
 * 2 decimals, and the last month takes the remainder, so the total equals the depreciable amount.
 */
class FixedAssetDepreciationService
{
    public const DOC_TYPE = 'fixed_asset';

    public function __construct(protected AccountingUtil $accountingUtil)
    {
    }

    /* ------------------------------------------------------------------ */
    /* Figures                                                             */
    /* ------------------------------------------------------------------ */

    public function depreciableAmount(FixedAsset $asset)
    {
        return round(max(0, (float) $asset->cost - (float) $asset->salvage_value), 2);
    }

    public function monthlyAmount(FixedAsset $asset)
    {
        return round($this->depreciableAmount($asset) / max(1, (int) $asset->useful_life_months), 2);
    }

    public function accumulated(FixedAsset $asset)
    {
        return round((float) FixedAssetDepreciation::where('fixed_asset_id', $asset->id)->sum('amount'), 2);
    }

    public function bookValue(FixedAsset $asset)
    {
        return round((float) $asset->cost - $this->accumulated($asset), 2);
    }

    /**
     * Planned schedule: [['year', 'month', 'amount', 'posted' => FixedAssetDepreciation|null], ...]
     */
    public function schedule(FixedAsset $asset)
    {
        $posted = FixedAssetDepreciation::where('fixed_asset_id', $asset->id)->get()
            ->keyBy(fn ($d) => $d->period_year.'-'.$d->period_month);
        $monthly = $this->monthlyAmount($asset);
        $total = $this->depreciableAmount($asset);
        $months = max(1, (int) $asset->useful_life_months);
        $start = Carbon::parse($asset->acquisition_date)->startOfMonth();

        $rows = [];
        $sum = 0;
        for ($i = 0; $i < $months; $i++) {
            $d = $start->copy()->addMonths($i);
            $amount = $i == $months - 1 ? round($total - $sum, 2) : $monthly;
            $sum = round($sum + $amount, 2);
            $rows[] = [
                'year' => $d->year,
                'month' => $d->month,
                'amount' => $amount,
                'accumulated' => $sum,
                'posted' => $posted->get($d->year.'-'.$d->month),
            ];
        }

        return $rows;
    }

    /* ------------------------------------------------------------------ */
    /* Documents                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * Registers an asset; with $credit_account_id the acquisition is posted
     * (debit the asset account, credit the paying / supplier account).
     */
    public function create(int $business_id, array $data, $credit_account_id, int $user_id)
    {
        $this->assertAccounts($business_id, array_filter([
            $data['asset_account_id'], $data['accumulated_depreciation_account_id'], $data['depreciation_expense_account_id'], $credit_account_id,
        ]));
        if ((float) $data['salvage_value'] > (float) $data['cost']) {
            throw new \InvalidArgumentException(__('accounting::lang.fa_salvage_over_cost'));
        }

        return DB::transaction(function () use ($business_id, $data, $credit_account_id, $user_id) {
            $asset = FixedAsset::create($data + [
                'business_id' => $business_id,
                'status' => 'active',
                'created_by' => $user_id,
            ]);

            if (! empty($credit_account_id)) {
                $mapping = $this->postEntry($business_id, 'FA', $asset->acquisition_date->format('Y-m-d').' 00:00:00',
                    __('accounting::lang.fa_acquisition_note', ['name' => $asset->name]), 'fixed_asset_acquisition', [
                        [$asset->asset_account_id, 'debit', (float) $asset->cost],
                        [$credit_account_id, 'credit', (float) $asset->cost],
                    ], $user_id);
                $asset->acquisition_mapping_id = $mapping->id;
                $asset->save();
            }

            LedgerService::audit($business_id, 'created', 'fixed_asset', $asset->id, $asset->name,
                __('accounting::lang.audit_fa_created_desc', ['name' => $asset->name]), null, $asset->only([
                    'name', 'cost', 'salvage_value', 'useful_life_months', 'acquisition_date',
                ]));

            return $asset;
        });
    }

    /**
     * Posts the depreciation of one month.
     *
     * @throws \InvalidArgumentException|\Modules\Accounting\Exceptions\PeriodLockedException
     */
    public function postMonthlyDepreciation(FixedAsset $asset, int $year, int $month, int $userId): FixedAssetDepreciation
    {
        if ($asset->status !== 'active') {
            throw new \InvalidArgumentException(__('accounting::lang.fixed_asset_inactive'));
        }
        $row = collect($this->schedule($asset))->first(fn ($r) => $r['year'] == $year && $r['month'] == $month);
        if (empty($row)) {
            throw new \InvalidArgumentException(__('accounting::lang.fa_period_outside_life', ['period' => sprintf('%04d-%02d', $year, $month)]));
        }
        if (! empty($row['posted'])) {
            throw new \InvalidArgumentException(__('accounting::lang.fa_period_already_posted', ['period' => sprintf('%04d-%02d', $year, $month)]));
        }
        // Months are posted in order, so the accumulated depreciation is always continuous
        $first_missing = collect($this->schedule($asset))->first(fn ($r) => empty($r['posted']));
        if ($first_missing['year'] != $year || $first_missing['month'] != $month) {
            throw new \InvalidArgumentException(__('accounting::lang.fa_post_in_order', ['period' => sprintf('%04d-%02d', $first_missing['year'], $first_missing['month'])]));
        }

        $amount = min($row['amount'], round($this->depreciableAmount($asset) - $this->accumulated($asset), 2));
        if ($amount <= 0) {
            throw new \InvalidArgumentException(__('accounting::lang.depreciation_already_or_zero'));
        }
        $date = Carbon::create($year, $month, 1)->endOfMonth()->startOfDay()->format('Y-m-d H:i:s');

        return DB::transaction(function () use ($asset, $amount, $year, $month, $userId, $date) {
            $mapping = $this->postEntry((int) $asset->business_id, 'DEP', $date, __('accounting::lang.depreciation_note', [
                'name' => $asset->name, 'y' => $year, 'm' => str_pad((string) $month, 2, '0', STR_PAD_LEFT),
            ]), 'fixed_asset_depreciation', [
                [$asset->depreciation_expense_account_id, 'debit', $amount],
                [$asset->accumulated_depreciation_account_id, 'credit', $amount],
            ], $userId);

            return FixedAssetDepreciation::create([
                'fixed_asset_id' => $asset->id,
                'period_year' => $year,
                'period_month' => $month,
                'amount' => $amount,
                'acc_trans_mapping_id' => $mapping->id,
            ]);
        });
    }

    /**
     * Posts every missing month of every active asset up to (and including) the given month.
     *
     * @return array ['posted' => n, 'amount' => x, 'errors' => [msg, ...]]
     */
    public function postUpTo(int $business_id, int $year, int $month, int $userId)
    {
        $result = ['posted' => 0, 'amount' => 0, 'errors' => []];
        $until = Carbon::create($year, $month, 1);
        $assets = FixedAsset::where('business_id', $business_id)->where('status', 'active')->orderBy('id')->get();
        foreach ($assets as $asset) {
            foreach ($this->schedule($asset) as $row) {
                if (! empty($row['posted'])) {
                    continue;
                }
                if (Carbon::create($row['year'], $row['month'], 1)->gt($until)) {
                    break;
                }
                try {
                    $dep = $this->postMonthlyDepreciation($asset, $row['year'], $row['month'], $userId);
                    $result['posted']++;
                    $result['amount'] = round($result['amount'] + (float) $dep->amount, 2);
                } catch (\InvalidArgumentException|\RuntimeException $e) {
                    $result['errors'][] = $asset->name.': '.$e->getMessage();
                    break;
                }
            }
        }

        return $result;
    }

    /**
     * Cancels the last posted month of an asset with a reversing entry.
     */
    public function reverseLastDepreciation(FixedAsset $asset, int $userId)
    {
        if ($asset->status !== 'active') {
            throw new \InvalidArgumentException(__('accounting::lang.fixed_asset_inactive'));
        }
        $last = FixedAssetDepreciation::where('fixed_asset_id', $asset->id)
            ->orderByDesc('period_year')->orderByDesc('period_month')->first();
        if (empty($last)) {
            throw new \InvalidArgumentException(__('accounting::lang.fa_nothing_to_reverse'));
        }

        return DB::transaction(function () use ($asset, $last, $userId) {
            $reversal = null;
            $mapping = AccountingAccTransMapping::where('business_id', $asset->business_id)->find($last->acc_trans_mapping_id);
            if (! empty($mapping) && empty($mapping->reversed_by_id)) {
                $reversal = LedgerService::reverse($mapping, null, null, $userId);
            }
            $last->delete();

            return $reversal;
        });
    }

    /**
     * Sale / scrapping: removes the cost and the accumulated depreciation; proceeds go to the
     * receiving account and the difference is a gain (credit) or loss (debit).
     */
    public function dispose(FixedAsset $asset, $date, float $proceeds, $proceeds_account_id, $gain_loss_account_id, int $userId)
    {
        if ($asset->status !== 'active') {
            throw new \InvalidArgumentException(__('accounting::lang.fixed_asset_inactive'));
        }
        $date = Carbon::parse($date);
        if ($date->lt(Carbon::parse($asset->acquisition_date))) {
            throw new \InvalidArgumentException(__('accounting::lang.fa_disposal_before_acquisition'));
        }
        if ($proceeds < 0) {
            throw new \InvalidArgumentException(__('accounting::lang.transfer_invalid_amount'));
        }
        if ($proceeds > 0 && empty($proceeds_account_id)) {
            throw new \InvalidArgumentException(__('accounting::lang.fa_proceeds_account_required'));
        }
        $this->assertAccounts((int) $asset->business_id, array_filter([$proceeds_account_id, $gain_loss_account_id]));

        $cost = round((float) $asset->cost, 2);
        $accumulated = $this->accumulated($asset);
        $result = round($proceeds + $accumulated - $cost, 2);   // > 0 gain, < 0 loss
        if ($result != 0 && empty($gain_loss_account_id)) {
            throw new \InvalidArgumentException(__('accounting::lang.fa_gain_loss_account_required'));
        }

        $lines = [];
        if ($accumulated > 0) {
            $lines[] = [$asset->accumulated_depreciation_account_id, 'debit', $accumulated];
        }
        if ($proceeds > 0) {
            $lines[] = [$proceeds_account_id, 'debit', $proceeds];
        }
        if ($result < 0) {
            $lines[] = [$gain_loss_account_id, 'debit', -$result];
        }
        $lines[] = [$asset->asset_account_id, 'credit', $cost];
        if ($result > 0) {
            $lines[] = [$gain_loss_account_id, 'credit', $result];
        }

        return DB::transaction(function () use ($asset, $date, $proceeds, $lines, $userId) {
            $mapping = $this->postEntry((int) $asset->business_id, 'FA', $date->format('Y-m-d H:i:s'),
                __('accounting::lang.fa_disposal_note', ['name' => $asset->name]), 'fixed_asset_disposal', $lines, $userId);

            $asset->status = 'disposed';
            $asset->disposal_date = $date->format('Y-m-d');
            $asset->disposal_proceeds = $proceeds;
            $asset->disposal_mapping_id = $mapping->id;
            $asset->save();

            LedgerService::audit($asset->business_id, 'disposed', 'fixed_asset', $asset->id, $asset->name,
                __('accounting::lang.audit_fa_disposed_desc', ['name' => $asset->name, 'ref' => $mapping->ref_no]));

            return $mapping;
        });
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array  $lines  [[account_id, debit|credit, amount], ...]
     */
    protected function postEntry(int $business_id, $prefix, $date, $note, $sub_type, array $lines, int $user_id)
    {
        $counter = $prefix == 'DEP' ? 'depreciation' : 'fixed_asset';
        $ref_count = $this->accountingUtil->setAndGetReferenceCount($counter, $business_id);

        $mapping = new AccountingAccTransMapping();
        $mapping->business_id = $business_id;
        $mapping->ref_no = $this->accountingUtil->generateReferenceNumber($counter, $ref_count, $business_id, $prefix);
        $mapping->type = self::DOC_TYPE;
        $mapping->note = $note;
        $mapping->created_by = $user_id;
        $mapping->operation_date = $date;
        $mapping->save();

        foreach ($lines as [$account_id, $type, $amount]) {
            AccountingAccountsTransaction::create([
                'acc_trans_mapping_id' => $mapping->id,
                'accounting_account_id' => $account_id,
                'type' => $type,
                'amount' => round($amount, 2),
                'sub_type' => $sub_type,
                'created_by' => $user_id,
                'operation_date' => $date,
                'note' => $note,
            ]);
        }

        return $mapping;
    }

    protected function assertAccounts(int $business_id, array $ids)
    {
        foreach (array_unique($ids) as $id) {
            $this->accountingUtil->assertPostableAccount($business_id, (int) $id);
        }
    }

    /**
     * Postable (leaf) accounts of the given primary types, for dropdowns.
     */
    public static function leafAccounts(int $business_id, array $types)
    {
        return AccountingAccount::where('business_id', $business_id)
            ->where('status', 'active')
            ->whereIn('account_primary_type', $types)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('accounting_accounts as children')
                    ->whereColumn('children.parent_account_id', 'accounting_accounts.id');
            })
            ->orderBy('gl_code')
            ->get(['id', 'name', 'gl_code'])
            ->mapWithKeys(fn ($a) => [$a->id => $a->gl_code.' - '.$a->name])
            ->all();
    }
}
