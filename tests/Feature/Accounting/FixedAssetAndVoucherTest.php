<?php

namespace Tests\Feature\Accounting;

use App\TransactionPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Entities\AccountingVoucher;
use Modules\Accounting\Exceptions\PeriodLockedException;
use Modules\Accounting\Services\FixedAssetDepreciationService;
use Modules\Accounting\Services\VoucherService;
use Modules\Accounting\Utils\AutoPostingEngine;

/**
 * Phase 4: fixed assets (depreciation, disposal) and receipt / payment voucher documents.
 */
class FixedAssetAndVoucherTest extends AccountingTestCase
{
    protected function assets()
    {
        return app(FixedAssetDepreciationService::class);
    }

    protected function newAsset($cost, $life, $date, $salvage = 0, $post_acquisition = true)
    {
        return $this->assets()->create($this->business_id, [
            'name' => 'phpunit asset',
            'acquisition_date' => $date,
            'cost' => $cost,
            'salvage_value' => $salvage,
            'useful_life_months' => $life,
            'asset_account_id' => $this->account('12106'),
            'accumulated_depreciation_account_id' => $this->account('12206'),
            'depreciation_expense_account_id' => $this->account('54401'),
        ], $post_acquisition ? $this->account('11201') : null, $this->user->id);
    }

    /* ------------------------------ fixed assets ------------------------------ */

    public function test_acquisition_entry_debits_the_asset_and_credits_the_payer(): void
    {
        $asset = $this->newAsset(900, 3, Carbon::now()->startOfMonth()->subMonths(4)->format('Y-m-d'));
        $this->assertNotEmpty($asset->acquisition_mapping_id);
        $lines = DB::table('accounting_accounts_transactions')->where('acc_trans_mapping_id', $asset->acquisition_mapping_id)->get();
        $this->assertEquals('debit', $lines->firstWhere('accounting_account_id', $this->account('12106'))->type);
        $this->assertEquals('credit', $lines->firstWhere('accounting_account_id', $this->account('11201'))->type);
        $this->assertSame([900.0, 900.0], $this->lineTotals($asset->acquisition_mapping_id));
    }

    public function test_schedule_totals_the_depreciable_amount_and_the_last_month_takes_the_remainder(): void
    {
        $asset = $this->newAsset(1000, 3, '2026-02-10', 0, false);
        $schedule = $this->assets()->schedule($asset);

        $this->assertSame([333.33, 333.33, 333.34], array_column($schedule, 'amount'));
        $this->assertSame([2, 3, 4], array_column($schedule, 'month'));
        $this->assertEquals(1000, end($schedule)['accumulated']);
    }

    public function test_depreciation_run_posts_every_missing_month_once(): void
    {
        $start = Carbon::now()->startOfMonth()->subMonths(5);
        $asset = $this->newAsset(1000, 3, $start->format('Y-m-d'), 100, false);

        $result = $this->assets()->postUpTo($this->business_id, Carbon::now()->year, Carbon::now()->month, $this->user->id);
        $this->assertEmpty($result['errors']);
        $this->assertSame(3, DB::table('accounting_fixed_asset_depreciations')->where('fixed_asset_id', $asset->id)->count());
        $this->assertEquals(900, $this->assets()->accumulated($asset));
        $this->assertEquals(100, $this->assets()->bookValue($asset));

        $again = $this->assets()->postUpTo($this->business_id, Carbon::now()->year, Carbon::now()->month, $this->user->id);
        $this->assertSame(0, $again['posted']);
    }

    public function test_months_are_posted_in_order(): void
    {
        $start = Carbon::now()->startOfMonth()->subMonths(5);
        $asset = $this->newAsset(1200, 12, $start->format('Y-m-d'), 0, false);
        $second = $start->copy()->addMonth();

        $this->expectException(\InvalidArgumentException::class);
        $this->assets()->postMonthlyDepreciation($asset, $second->year, $second->month, $this->user->id);
    }

    public function test_depreciation_of_a_closed_month_is_refused(): void
    {
        $month = $this->pastMonth();
        $asset = $this->newAsset(1200, 12, $month->format('Y-m-d'), 0, false);
        $this->lock($month);

        $this->expectException(PeriodLockedException::class);
        $this->assets()->postMonthlyDepreciation($asset, $month->year, $month->month, $this->user->id);
    }

    public function test_reversing_the_last_month_allows_posting_it_again(): void
    {
        $start = Carbon::now()->startOfMonth()->subMonths(3);
        $asset = $this->newAsset(1200, 12, $start->format('Y-m-d'), 0, false);
        $this->assets()->postUpTo($this->business_id, $start->year, $start->month, $this->user->id);
        $mapping_id = DB::table('accounting_fixed_asset_depreciations')->where('fixed_asset_id', $asset->id)->value('acc_trans_mapping_id');

        $reversal = $this->assets()->reverseLastDepreciation($asset, $this->user->id);
        $this->assertSame($mapping_id, (int) $reversal->reversal_of_id);
        $this->assertEquals(0, $this->assets()->accumulated($asset));

        $this->assets()->postMonthlyDepreciation($asset, $start->year, $start->month, $this->user->id);
        $this->assertEquals(100, $this->assets()->accumulated($asset));
    }

    public function test_disposal_books_a_gain_or_loss_and_closes_the_asset(): void
    {
        $start = Carbon::now()->startOfMonth()->subMonths(8);
        $asset = $this->newAsset(1200, 12, $start->format('Y-m-d'), 0, false);
        $this->assets()->postUpTo($this->business_id, $start->copy()->addMonths(5)->year, $start->copy()->addMonths(5)->month, $this->user->id);
        $this->assertEquals(600, $this->assets()->accumulated($asset));

        // proceeds 700 > book value 600: gain 100
        $mapping = $this->assets()->dispose($asset, Carbon::now()->format('Y-m-d'), 700, $this->account('11101'), $this->account('43101'), $this->user->id);
        $lines = DB::table('accounting_accounts_transactions')->where('acc_trans_mapping_id', $mapping->id)->get()
            ->mapWithKeys(fn ($l) => [$l->accounting_account_id.'-'.$l->type => (float) $l->amount]);

        $this->assertEquals(600, $lines[$this->account('12206').'-debit']);
        $this->assertEquals(700, $lines[$this->account('11101').'-debit']);
        $this->assertEquals(1200, $lines[$this->account('12106').'-credit']);
        $this->assertEquals(100, $lines[$this->account('43101').'-credit']);
        $this->assertSame([1300.0, 1300.0], $this->lineTotals($mapping->id));
        $this->assertSame('disposed', $asset->fresh()->status);

        $this->expectException(\InvalidArgumentException::class);
        $this->assets()->postMonthlyDepreciation($asset->fresh(), Carbon::now()->year, Carbon::now()->month, $this->user->id);
    }

    /* ------------------------------ vouchers ------------------------------ */

    public function test_voucher_numbers_are_independent_per_type_and_sequential(): void
    {
        $service = app(VoucherService::class);
        $rv1 = $service->nextNumber($this->business_id, 'receipt');
        $rv2 = $service->nextNumber($this->business_id, 'receipt');
        $pv1 = $service->nextNumber($this->business_id, 'payment');

        $year = Carbon::now()->year;
        $this->assertMatchesRegularExpression("#^RV$year/\\d{4}$#", $rv1);
        $this->assertMatchesRegularExpression("#^PV$year/\\d{4}$#", $pv1);
        $this->assertSame((int) substr($rv1, -4) + 1, (int) substr($rv2, -4));
    }

    public function test_receipt_voucher_numbers_its_payment_and_cancelling_reverses_and_removes_it(): void
    {
        $contact = DB::table('contacts')->where('business_id', $this->business_id)->where('type', 'customer')
            ->where('name', '!=', 'Walk-In Customer')->value('id');
        $payment = TransactionPayment::create([
            'business_id' => $this->business_id, 'amount' => 40, 'method' => 'cash', 'paid_on' => Carbon::now()->format('Y-m-d H:i:s'),
            'created_by' => $this->user->id, 'payment_for' => $contact, 'payment_type' => 'credit', 'is_advance' => 1,
        ]);
        $voucher = app(VoucherService::class)->registerPayment('receipt', $payment, $contact);
        $this->assertSame($voucher->voucher_no, $payment->fresh()->payment_ref_no);

        app(AutoPostingEngine::class)->postPayment($payment->id);
        $entry = AccountingAccTransMapping::where('transaction_payment_id', $payment->id)->first();
        $this->assertSame($voucher->voucher_no, $entry->ref_no);

        $reversal = app(VoucherService::class)->cancel($voucher, 'phpunit');
        AutoPostingEngine::flushQueue();

        $this->assertSame(AccountingVoucher::STATUS_CANCELLED, $voucher->fresh()->status);
        $this->assertNull(TransactionPayment::find($payment->id), 'the payment is removed');
        $this->assertNotNull($entry->fresh(), 'the posted entry is kept');
        $this->assertSame($reversal->id, (int) $entry->fresh()->reversed_by_id);
        $this->assertSame([40.0, 40.0], $this->lineTotals($reversal->id));

        $this->expectException(\InvalidArgumentException::class);
        app(VoucherService::class)->cancel($voucher->fresh());
    }

    public function test_account_voucher_cancel_posts_a_reversal(): void
    {
        $entry = $this->entry([['52201', 'debit', 25], ['11101', 'credit', 25]], Carbon::now(), 'payment_voucher',
            app(VoucherService::class)->nextNumber($this->business_id, 'payment'));
        $voucher = app(VoucherService::class)->registerMapping('payment', $entry, $this->account('52201'), $this->account('11101'), 25);

        $reversal = app(VoucherService::class)->cancel($voucher, 'phpunit');

        $this->assertSame($entry->id, (int) $reversal->reversal_of_id);
        $this->assertSame($reversal->id, (int) $voucher->fresh()->reversal_mapping_id);
        $this->assertTrue(DB::table('accounting_audit_logs')->where('entity', 'voucher')->where('entity_id', $voucher->id)->where('action', 'cancelled')->exists());
    }
}
