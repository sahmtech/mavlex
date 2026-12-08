<?php

namespace Tests\Feature\Accounting;

use App\Transaction;
use App\TransactionPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Utils\AutoPostingEngine;

/**
 * Automatic posting engine (phase 2) with the phase 4 rules: unchanged operations keep their entry,
 * changed ones are re-posted and logged, and an entry of a closed month is reversed instead of deleted.
 * Includes the cases that failed during the review.
 */
class AutoPostingTest extends AccountingTestCase
{
    protected function engine()
    {
        return app(AutoPostingEngine::class);
    }

    protected function customerId()
    {
        $id = DB::table('contacts')->where('business_id', $this->business_id)->where('type', 'customer')
            ->where('name', '!=', 'Walk-In Customer')->orderBy('id')->value('id');
        $this->assertNotEmpty($id);

        return (int) $id;
    }

    /** An on-account cash receipt created by the test */
    protected function receipt($amount, $date)
    {
        return TransactionPayment::create([
            'business_id' => $this->business_id,
            'amount' => $amount,
            'method' => 'cash',
            'paid_on' => Carbon::parse($date)->format('Y-m-d H:i:s'),
            'created_by' => $this->user->id,
            'payment_for' => $this->customerId(),
            'payment_type' => 'credit',
            'is_advance' => 1,
            'payment_ref_no' => 'PHPUNIT-'.uniqid(),
        ]);
    }

    protected function postedFor($payment_id)
    {
        return AccountingAccTransMapping::where('transaction_payment_id', $payment_id)->where('type', 'auto_payment')->get();
    }

    public function test_every_automatic_entry_is_balanced(): void
    {
        $unbalanced = DB::table('accounting_acc_trans_mappings as m')
            ->join('accounting_accounts_transactions as l', 'l.acc_trans_mapping_id', '=', 'm.id')
            ->where('m.business_id', $this->business_id)
            ->where('m.type', 'like', 'auto\_%')
            ->groupBy('m.id', 'm.ref_no')
            ->havingRaw("ROUND(SUM(IF(l.type='debit', l.amount, 0)), 2) <> ROUND(SUM(IF(l.type='credit', l.amount, 0)), 2) OR COUNT(*) < 2")
            ->pluck('m.ref_no');
        $this->assertCount(0, $unbalanced, 'Unbalanced automatic entries: '.$unbalanced->implode(', '));
    }

    public function test_a_receipt_is_posted_with_its_payment_reference(): void
    {
        $payment = $this->receipt(15, Carbon::now());
        $this->assertSame('posted', $this->engine()->postPayment($payment->id));

        $mappings = $this->postedFor($payment->id);
        $this->assertCount(1, $mappings);
        $this->assertSame($payment->payment_ref_no, $mappings[0]->ref_no);
        $this->assertSame([15.0, 15.0], $this->lineTotals($mappings[0]->id));
        $this->assertTrue(DB::table('accounting_accounts_transactions')->where('acc_trans_mapping_id', $mappings[0]->id)
            ->where('type', 'debit')->where('accounting_account_id', $this->account('11101'))->exists(), 'cash is debited');
    }

    public function test_reposting_an_unchanged_operation_keeps_the_same_entry(): void
    {
        $payment = $this->receipt(15, Carbon::now());
        $this->engine()->postPayment($payment->id);
        $first = $this->postedFor($payment->id)->first();

        $this->engine()->postPayment($payment->id);

        $this->assertSame([$first->id], $this->postedFor($payment->id)->pluck('id')->all());
        $this->assertFalse(DB::table('accounting_audit_logs')->where('entity_id', $first->id)->where('action', 'replaced')->exists());
    }

    public function test_a_changed_operation_is_reposted_and_the_old_entry_kept_in_the_audit_log(): void
    {
        $payment = $this->receipt(15, Carbon::now());
        $this->engine()->postPayment($payment->id);
        $old = $this->postedFor($payment->id)->first();

        $payment->amount = 20;
        $payment->save();
        $this->engine()->postPayment($payment->id);

        $new = $this->postedFor($payment->id);
        $this->assertCount(1, $new);
        $this->assertNotSame($old->id, $new[0]->id);
        $this->assertSame([20.0, 20.0], $this->lineTotals($new[0]->id));
        $log = DB::table('accounting_audit_logs')->where('entity', 'auto_entry')->where('entity_id', $old->id)->where('action', 'replaced')->first();
        $this->assertNotNull($log);
        $this->assertEquals(15, json_decode($log->old_values, true)['lines'][0]['amount']);
    }

    public function test_deleting_the_source_of_a_closed_month_entry_reverses_it_instead_of_deleting(): void
    {
        $month = $this->pastMonth();
        $payment = $this->receipt(15, $month->copy()->addDays(9));
        $this->engine()->postPayment($payment->id);
        $original = $this->postedFor($payment->id)->first();
        $this->assertNotNull($original);
        $this->lock($month);

        $payment_id = $payment->id;
        $payment->delete();
        $this->engine()->postPayment($payment_id);

        $original = $original->fresh();
        $this->assertNotNull($original, 'the closed month entry is kept');
        $this->assertNotEmpty($original->reversed_by_id);
        $reversal = AccountingAccTransMapping::find($original->reversed_by_id);
        $this->assertSame(Carbon::now()->format('Y-m'), Carbon::parse($reversal->operation_date)->format('Y-m'));
        $this->assertSame($this->lineTotals($original->id), $this->lineTotals($reversal->id));
    }

    public function test_deleting_the_source_in_an_open_month_removes_the_entry_and_logs_it(): void
    {
        $payment = $this->receipt(15, Carbon::now());
        $this->engine()->postPayment($payment->id);
        $entry = $this->postedFor($payment->id)->first();

        $payment_id = $payment->id;
        $payment->delete();
        $this->assertSame('removed', $this->engine()->postPayment($payment_id));

        $this->assertNull($entry->fresh());
        $this->assertTrue(DB::table('accounting_audit_logs')->where('entity_id', $entry->id)->where('action', 'deleted')->exists());
    }

    public function test_posting_into_a_closed_month_is_refused_and_logged_as_a_failure(): void
    {
        $month = $this->pastMonth();
        $this->lock($month);
        $payment = $this->receipt(15, $month->copy()->addDays(9));

        $this->assertSame('failed', $this->engine()->postPayment($payment->id));
        $this->assertCount(0, $this->postedFor($payment->id));
        $message = DB::table('accounting_auto_posting_logs')->where('transaction_payment_id', $payment->id)->value('message');
        $this->assertStringContainsString($month->format('Y-m'), (string) $message);
    }

    /** Review failure: opening stock has no invoice / reference number, posting failed on a null ref. */
    public function test_operations_without_a_number_get_a_reference(): void
    {
        $ref = new \ReflectionMethod(AutoPostingEngine::class, 'transactionRef');
        $ref->setAccessible(true);
        $tx = new Transaction();
        $tx->id = 987654;
        $this->assertSame('#987654', $ref->invoke(null, $tx));
        $tx->ref_no = 'R-1';
        $this->assertSame('R-1', $ref->invoke(null, $tx));
        $tx->invoice_no = 'INV-1';
        $this->assertSame('INV-1', $ref->invoke(null, $tx));
    }

    /** Review failure: branch cost centers were named "فرع فرع ...". */
    public function test_branch_cost_centers_are_not_double_prefixed(): void
    {
        $location = DB::table('business_locations')->where('business_id', $this->business_id)->value('id');
        $id = $this->engine()->branchCostCenterId($this->business_id, $location);
        $this->assertNotEmpty($id);
        $names = DB::table('accounting_cost_centers')->where('business_id', $this->business_id)->get(['ar_name', 'name'])
            ->flatMap(fn ($c) => [$c->ar_name, $c->name]);
        foreach ($names as $name) {
            $this->assertDoesNotMatchRegularExpression('/^فرع\s+فرع/u', (string) $name);
        }
    }

    /** Review failure: an expense refund was not posted; it must be the mirror of the expense. */
    public function test_expense_refund_is_the_mirror_of_an_expense(): void
    {
        $expense = AccountingAccTransMapping::where('business_id', $this->business_id)->where('type', 'auto_expense')->first();
        $refund = AccountingAccTransMapping::where('business_id', $this->business_id)->where('type', 'auto_expense_refund')->first();
        if (! $expense || ! $refund) {
            $this->markTestSkipped('No expense / expense refund in the test business');
        }
        $sides = fn ($m) => DB::table('accounting_accounts_transactions')->where('acc_trans_mapping_id', $m->id)->pluck('type', 'accounting_account_id');
        $e = $sides($expense);
        $r = $sides($refund);
        $common = $e->keys()->intersect($r->keys());
        $this->assertNotEmpty($common, 'the refund uses the accounts of the expense rule');
        foreach ($common as $account_id) {
            $this->assertNotSame($e[$account_id], $r[$account_id], "account $account_id is on the same side");
        }
    }

    /** Review failure: purchase returns had no VAT line. */
    public function test_purchase_return_with_vat_has_a_vat_line(): void
    {
        $returns = AccountingAccTransMapping::where('business_id', $this->business_id)->where('type', 'auto_purchase_return')->get();
        if ($returns->isEmpty()) {
            $this->markTestSkipped('No purchase return in the test business');
        }
        foreach ($returns as $mapping) {
            $tx = Transaction::find($mapping->transaction_id);
            $vat = $this->engine()->transactionAmounts($tx)['vat_amount'];
            $lines = DB::table('accounting_accounts_transactions')->where('acc_trans_mapping_id', $mapping->id)->count();
            if ($vat > 0) {
                $this->assertGreaterThanOrEqual(3, $lines, "return {$mapping->ref_no} has VAT $vat but no VAT line");
            }
        }
    }
}
