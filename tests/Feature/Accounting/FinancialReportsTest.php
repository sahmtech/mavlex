<?php

namespace Tests\Feature\Accounting;

use Carbon\Carbon;
use Modules\Accounting\Services\LedgerService;
use Modules\Accounting\Utils\AccountingUtil;
use Modules\Accounting\Utils\FinancialReports;

/**
 * Reports (phase 3) on the live ledger of the test business, and their behaviour with
 * phase 4 reversals.
 */
class FinancialReportsTest extends AccountingTestCase
{
    protected function reports()
    {
        return app(FinancialReports::class);
    }

    protected function yearBounds()
    {
        $start = $this->reports()->financialYearStart($this->business_id, Carbon::now());

        return [$start, Carbon::parse($start)->addYear()->subDay()->format('Y-m-d')];
    }

    /** Review failure: the trial balance did not balance. */
    public function test_trial_balance_debits_equal_credits(): void
    {
        [$start, $end] = $this->yearBounds();
        $m = collect($this->reports()->movements($this->business_id, $start, $end));

        $this->assertEquals(
            round($m->sum('od') + $m->sum('pd'), 2),
            round($m->sum('oc') + $m->sum('pc'), 2)
        );
    }

    /** Review failure: the balance sheet did not balance and ignored the period result. */
    public function test_balance_sheet_assets_equal_liabilities_equity_and_profit(): void
    {
        [, $end] = $this->yearBounds();
        $accounts = $this->reports()->accounts($this->business_id);
        $movements = $this->reports()->movements($this->business_id, null, $end);

        $by_type = [];
        foreach ($movements as $id => $mv) {
            $type = $accounts[$id]->account_primary_type ?? 'unknown';
            $by_type[$type] = ($by_type[$type] ?? 0) + $mv['pd'] - $mv['pc'];  // debit - credit
        }
        $this->assertArrayNotHasKey('unknown', $by_type);

        $assets = $by_type['asset'] ?? 0;
        $liabilities = -($by_type['liability'] ?? 0);
        $equity = -($by_type['equity'] ?? 0);
        $profit = -($by_type['income'] ?? 0) - ($by_type['expenses'] ?? 0);

        $this->assertEquals(round($assets, 2), round($liabilities + $equity + $profit, 2));
    }

    /** Review failure: the account statement running balance did not match the trial balance. */
    public function test_statement_closing_matches_account_movements(): void
    {
        [$start, $end] = $this->yearBounds();
        $bank = $this->account('11201');
        $statement = $this->reports()->statement($this->business_id, [$bank], $start, $end);
        $mv = $this->reports()->movements($this->business_id, $start, $end)[$bank] ?? ['od' => 0, 'oc' => 0, 'pd' => 0, 'pc' => 0];

        // Opening balance lines dated in the year are in the statement's period lines and in the
        // trial balance's opening column: the closing balance is the same
        $this->assertEquals(round($mv['od'] + $mv['pd'] - $mv['oc'] - $mv['pc'], 2), round($statement['closing'], 2));
        $this->assertEquals(round($statement['opening'] + $statement['total_debit'] - $statement['total_credit'], 2), round($statement['closing'], 2));

        // the running balance of the last line is the closing balance
        $last = (clone $statement['query'])->get()->last();
        if ($last) {
            $this->assertEquals(round($statement['closing'], 2), round((float) $last->balance, 2));
        }
    }

    /** Review failure: a parent account statement did not include its sub accounts. */
    public function test_parent_account_totals_include_children(): void
    {
        [$start, $end] = $this->yearBounds();
        $accounts = $this->reports()->accounts($this->business_id);
        $rolled = $this->reports()->rollUp($accounts, $this->reports()->movements($this->business_id, $start, $end));
        $parent = $rolled->first(fn ($a) => ! $a->is_leaf && $a->depth == 1 && $a->account_primary_type == 'asset');
        $children = $rolled->filter(fn ($a) => $a->parent_account_id == $parent->id);

        $this->assertEquals(round($children->sum('pd'), 2), round($parent->pd, 2));
        $this->assertEquals(round($children->sum('pc'), 2), round($parent->pc, 2));
    }

    public function test_a_reversed_entry_leaves_the_reports_unchanged(): void
    {
        [$start, $end] = $this->yearBounds();
        $before = $this->reports()->movements($this->business_id, $start, $end);

        $entry = $this->entry([['52201', 'debit', 123.45], ['11101', 'credit', 123.45]], Carbon::now());
        LedgerService::reverse($entry);
        $after = $this->reports()->movements($this->business_id, $start, $end);

        foreach (['52201', '11101'] as $gl) {
            $id = $this->account($gl);
            $b = $before[$id] ?? ['od' => 0, 'oc' => 0, 'pd' => 0, 'pc' => 0];
            $a = $after[$id];
            $this->assertEquals(round($b['pd'] - $b['pc'], 2), round($a['pd'] - $a['pc'], 2), "balance of $gl changed");
            $this->assertEquals(round($b['pd'] + 123.45, 2), round($a['pd'], 2), "$gl shows both entries");
        }
    }

    public function test_a_reversed_opening_balance_nets_to_zero_in_the_opening_column(): void
    {
        [$start, $end] = $this->yearBounds();
        $account = $this->account('12701');
        $util = app(AccountingUtil::class);
        $before = $this->reports()->movements($this->business_id, $start, $end)[$account] ?? ['od' => 0, 'oc' => 0, 'pd' => 0, 'pc' => 0];

        $line = $util->createOpeningBalance($this->business_id, $account, 'debit', 300, $this->user->id);
        $mid = $this->reports()->movements($this->business_id, $start, $end)[$account];
        $this->assertEquals(round($before['od'] + 300, 2), round($mid['od'], 2));

        $reversal = $util->deleteOpeningBalance($this->business_id, $line->id);
        $this->assertNotEmpty($reversal->reversal_of_id);
        $after = $this->reports()->movements($this->business_id, $start, $end)[$account];
        $this->assertEquals(round($before['od'] - $before['oc'], 2), round($after['od'] - $after['oc'], 2));
        $this->assertEquals(round($before['pd'], 2), round($after['pd'], 2), 'nothing moves to the period columns');
    }
}
