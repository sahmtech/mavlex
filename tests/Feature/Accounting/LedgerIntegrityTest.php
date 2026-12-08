<?php

namespace Tests\Feature\Accounting;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccountsTransaction;
use Modules\Accounting\Exceptions\PeriodLockedException;
use Modules\Accounting\Services\LedgerService;

/**
 * Phase 4: reversing entries instead of deletion, closed periods and the audit log.
 */
class LedgerIntegrityTest extends AccountingTestCase
{
    public function test_reversal_swaps_every_line_and_links_both_entries(): void
    {
        $entry = $this->entry([['52201', 'debit', 120.5], ['11101', 'credit', 120.5]], Carbon::now());

        $reversal = LedgerService::reverse($entry, null, 'phpunit');

        $this->assertSame($entry->id, (int) $reversal->reversal_of_id);
        $this->assertSame($reversal->id, (int) $entry->fresh()->reversed_by_id);
        $this->assertSame('R-'.$entry->ref_no, $reversal->ref_no);

        $original = AccountingAccountsTransaction::where('acc_trans_mapping_id', $entry->id)->get();
        $reversed = AccountingAccountsTransaction::where('acc_trans_mapping_id', $reversal->id)->get();
        $this->assertCount($original->count(), $reversed);
        foreach ($original as $line) {
            $this->assertTrue($reversed->contains(fn ($r) => $r->accounting_account_id == $line->accounting_account_id
                && $r->type != $line->type && (float) $r->amount == (float) $line->amount));
        }

        // Both entries together leave every account unchanged
        $net = DB::table('accounting_accounts_transactions')->whereIn('acc_trans_mapping_id', [$entry->id, $reversal->id])
            ->selectRaw("accounting_account_id, SUM(IF(type='debit', amount, -amount)) as net")->groupBy('accounting_account_id')->pluck('net');
        foreach ($net as $value) {
            $this->assertEquals(0, round((float) $value, 4));
        }
    }

    public function test_an_entry_cannot_be_reversed_twice_nor_a_reversal_reversed(): void
    {
        $entry = $this->entry([['52201', 'debit', 10], ['11101', 'credit', 10]], Carbon::now());
        $reversal = LedgerService::reverse($entry);

        try {
            LedgerService::reverse($entry->fresh());
            $this->fail('second reversal accepted');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString($entry->ref_no, $e->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        LedgerService::reverse($reversal->fresh());
    }

    public function test_reversal_is_written_to_the_audit_log(): void
    {
        $entry = $this->entry([['52201', 'debit', 10], ['11101', 'credit', 10]], Carbon::now());
        LedgerService::reverse($entry, null, 'phpunit reason');

        $log = DB::table('accounting_audit_logs')->where('business_id', $this->business_id)
            ->where('action', 'reversed')->where('entity_id', $entry->id)->first();
        $this->assertNotNull($log);
        $this->assertSame($this->user->id, (int) $log->user_id);
        $this->assertStringContainsString('phpunit reason', $log->description);
        $old = json_decode($log->old_values, true);
        $this->assertCount(2, $old['lines']);
    }

    public function test_no_entry_can_be_posted_in_a_closed_month(): void
    {
        $month = $this->pastMonth();
        $this->lock($month);

        $this->expectException(PeriodLockedException::class);
        $this->entry([['52201', 'debit', 10], ['11101', 'credit', 10]], $month->copy()->addDays(10));
    }

    public function test_lines_of_a_closed_month_cannot_be_changed_or_deleted(): void
    {
        $month = $this->pastMonth();
        $entry = $this->entry([['52201', 'debit', 10], ['11101', 'credit', 10]], $month->copy()->addDays(10));
        $this->lock($month);
        $line = AccountingAccountsTransaction::where('acc_trans_mapping_id', $entry->id)->first();

        foreach ([
            'update amount' => function () use ($line) {
                $line->amount = 99;
                $line->save();
            },
            'delete line' => fn () => $line->delete(),
            'delete entry' => fn () => $entry->delete(),
            'move date out' => function () use ($entry) {
                $entry->operation_date = Carbon::now()->format('Y-m-d H:i:s');
                $entry->save();
            },
        ] as $label => $action) {
            try {
                $action();
                $this->fail("$label accepted in a closed month");
            } catch (PeriodLockedException $e) {
                $this->assertStringContainsString($month->format('Y-m'), $e->getMessage());
            }
            $entry->refresh();
            $line->refresh();
        }
        $this->assertEquals(10, (float) $line->fresh()->amount);
    }

    public function test_an_entry_can_not_be_moved_into_a_closed_month(): void
    {
        $month = $this->pastMonth();
        $this->lock($month);
        $entry = $this->entry([['52201', 'debit', 10], ['11101', 'credit', 10]], Carbon::now());

        $this->expectException(PeriodLockedException::class);
        $entry->operation_date = $month->copy()->addDays(3)->format('Y-m-d H:i:s');
        $entry->save();
    }

    public function test_an_entry_of_a_closed_month_is_corrected_by_a_reversal_in_an_open_month(): void
    {
        $month = $this->pastMonth();
        $entry = $this->entry([['52201', 'debit', 10], ['11101', 'credit', 10]], $month->copy()->addDays(10));
        $this->lock($month);

        $reversal = LedgerService::reverse($entry);

        $this->assertFalse(LedgerService::isLocked($this->business_id, $reversal->operation_date));
        $this->assertSame(Carbon::now()->format('Y-m'), Carbon::parse($reversal->operation_date)->format('Y-m'));
    }

    public function test_a_reopened_month_accepts_entries_again(): void
    {
        $month = $this->pastMonth();
        $this->lock($month);
        $this->assertTrue(LedgerService::isLocked($this->business_id, $month->copy()->addDays(5)));

        DB::table('accounting_period_locks')->where('business_id', $this->business_id)
            ->where('lock_year', $month->year)->where('lock_month', $month->month)->delete();
        LedgerService::forgetLocks($this->business_id);

        $entry = $this->entry([['52201', 'debit', 10], ['11101', 'credit', 10]], $month->copy()->addDays(5));
        $this->assertNotNull($entry->id);
    }
}
