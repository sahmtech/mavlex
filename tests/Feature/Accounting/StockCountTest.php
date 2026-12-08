<?php

namespace Tests\Feature\Accounting;

use App\PurchaseLine;
use App\Services\StockCountService;
use App\StockCount;
use App\StockCountLine;
use App\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Entities\AccountingAccTransMapping;
use Modules\Accounting\Exceptions\PeriodLockedException;
use Modules\Accounting\Utils\AutoPostingEngine;

/**
 * Stocktake variances (فروقات الجرد): counting, approval into stock + accounting, cancel, guards.
 * Uses the stock items of the test business in one of its branches with consistent stock layers.
 */
class StockCountTest extends AccountingTestCase
{
    /** @var StockCountService */
    protected $service;

    protected $location_id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(StockCountService::class);

        // A branch where some stock item has stock layers equal to its quantity
        $row = DB::table('variation_location_details as vld')
            ->join('products as p', 'p.id', '=', 'vld.product_id')
            ->where('p.business_id', $this->business_id)
            ->where('p.enable_stock', 1)
            ->where('vld.qty_available', '>=', 50)
            ->orderBy('vld.location_id', 'desc')
            ->get(['vld.location_id', 'vld.variation_id', 'vld.qty_available'])
            ->first(fn ($r) => abs($this->layers($r->location_id, $r->variation_id) - (float) $r->qty_available) < 0.0001);
        if (empty($row)) {
            $this->markTestSkipped('No stock item with consistent stock layers in the test business');
        }
        $this->location_id = (int) $row->location_id;
    }

    protected function layers($location_id, $variation_id)
    {
        return (float) DB::table('purchase_lines as PL')
            ->join('transactions as t', 't.id', '=', 'PL.transaction_id')
            ->where('t.business_id', $this->business_id)
            ->where('t.location_id', $location_id)
            ->whereIn('t.type', ['purchase', 'purchase_transfer', 'opening_stock', 'production_purchase'])
            ->where('t.status', 'received')
            ->where('PL.variation_id', $variation_id)
            ->sum(DB::raw('PL.quantity - PL.quantity_sold - PL.quantity_adjusted - PL.quantity_returned - PL.mfg_quantity_used'));
    }

    protected function qty($variation_id)
    {
        return round((float) DB::table('variation_location_details')
            ->where('location_id', $this->location_id)->where('variation_id', $variation_id)->sum('qty_available'), 4);
    }

    /** Consistent stock lines of the branch (layers = quantity, at least 50) */
    protected function consistentLines(StockCount $count, $how_many = 2)
    {
        $lines = StockCountLine::where('stock_count_id', $count->id)->get()
            ->filter(fn ($l) => $l->system_qty >= 50 && abs($this->layers($this->location_id, $l->variation_id) - (float) $l->system_qty) < 0.0001)
            ->values();
        if ($lines->count() < $how_many) {
            $this->markTestSkipped('Not enough consistent stock items in the branch');
        }

        return $lines->take($how_many);
    }

    protected function newCount($scope = 'all', $date = null)
    {
        return $this->service->create($this->business_id, $this->user->id, [
            'location_id' => $this->location_id,
            'count_date' => ($date ?: Carbon::now())->format('Y-m-d H:i:s'),
            'scope_type' => $scope,
            'scope_id' => null,
            'notes' => 'phpunit',
        ]);
    }

    protected function autoMappings($transaction_id)
    {
        return AccountingAccTransMapping::where('transaction_id', $transaction_id)
            ->whereNull('transaction_payment_id')
            ->where('type', 'like', 'auto\_%')
            ->whereNull('reversed_by_id')
            ->get();
    }

    protected function accountLines($mapping_id)
    {
        return DB::table('accounting_accounts_transactions as t')
            ->join('accounting_accounts as a', 'a.id', '=', 't.accounting_account_id')
            ->where('t.acc_trans_mapping_id', $mapping_id)
            ->get(['a.gl_code', 't.type', 't.amount']);
    }

    public function test_count_snapshots_the_branch_quantities()
    {
        $count = $this->newCount();

        $this->assertSame(StockCount::STATUS_COUNTING, $count->status);
        $this->assertStringStartsWith('ST'.date('Y').'/', $count->ref_no);
        $lines = StockCountLine::where('stock_count_id', $count->id)->get();
        $this->assertNotEmpty($lines);
        foreach ($lines as $line) {
            $this->assertEquals($this->qty($line->variation_id), (float) $line->system_qty, 'snapshot of '.$line->variation_id);
            $this->assertNull($line->counted_qty);
        }

        // Manual scope starts empty; a scanned code adds the item
        $manual = $this->newCount('manual');
        $this->assertSame(0, StockCountLine::where('stock_count_id', $manual->id)->count());
        $sku = DB::table('variations')->where('id', $lines->first()->variation_id)->value('sub_sku');
        $variation_id = $this->service->findVariationByCode($this->business_id, $sku);
        $this->assertEquals($lines->first()->variation_id, $variation_id);
        $added = $this->service->addVariation($manual, $variation_id);
        $this->assertEquals($this->qty($variation_id), (float) $added->system_qty);
        $this->assertNull($this->service->findVariationByCode($this->business_id, 'NO-SUCH-CODE-'.uniqid()));
    }

    public function test_variance_is_measured_from_the_quantity_when_counted()
    {
        $count = $this->newCount();
        $line = $this->consistentLines($count, 1)->first();
        $book = (float) $line->system_qty;

        $this->service->saveCounts($count, [$line->id => ['counted_qty' => (string) ($book - 3), 'reason' => 'damaged', 'note' => 'x']], $this->user->id);
        $line->refresh();
        $this->assertEquals($book, (float) $line->book_qty);
        $this->assertEquals(-3, (float) $line->difference);
        $this->assertSame('damaged', $line->reason);

        // A sale after the item was counted moves the stock but not the variance
        app(\App\Utils\ProductUtil::class)->decreaseProductQuantity($line->product_id, $line->variation_id, $this->location_id, 2);
        $this->service->saveCounts($count, [$line->id => ['note' => 'after sale']], $this->user->id);
        $line->refresh();
        $this->assertEquals(-3, (float) $line->difference);

        // A new counted quantity is measured again from the stock of that moment
        $this->service->saveCounts($count, [$line->id => ['counted_qty' => (string) ($book - 4)]], $this->user->id);
        $line->refresh();
        $this->assertEquals($book - 2, (float) $line->book_qty);
        $this->assertEquals(-2, (float) $line->difference);

        // Clearing the count
        $this->service->saveCounts($count, [$line->id => ['counted_qty' => '']], $this->user->id);
        $line->refresh();
        $this->assertNull($line->counted_qty);
        $this->assertNull($line->book_qty);
        $this->assertEquals(0, (float) $line->difference);

        $this->expectException(\RuntimeException::class);
        $this->service->saveCounts($count, [$line->id => ['counted_qty' => '-1']], $this->user->id);
    }

    public function test_approval_adjusts_stock_at_average_cost_and_posts_entries()
    {
        $count = $this->newCount();
        [$short, $over] = $this->consistentLines($count, 2)->all();
        $others = StockCountLine::where('stock_count_id', $count->id)->whereNotIn('id', [$short->id, $over->id])->get();
        $other_qty = $others->mapWithKeys(fn ($l) => [$l->variation_id => $this->qty($l->variation_id)]);

        $avg = $this->service->averageCosts($this->business_id, $this->location_id, [$short->variation_id, $over->variation_id]);
        $short_qty = $this->qty($short->variation_id);
        $over_qty = $this->qty($over->variation_id);

        $this->service->saveCounts($count, [
            $short->id => ['counted_qty' => (string) ($short_qty - 4), 'reason' => 'lost'],
            $over->id => ['counted_qty' => (string) ($over_qty + 6), 'reason' => 'found'],
        ], $this->user->id);

        $this->service->approve($count, $this->user->id);
        AutoPostingEngine::flushQueue();
        $count->refresh();

        $this->assertSame(StockCount::STATUS_APPROVED, $count->status);
        $this->assertEquals($short_qty - 4, $this->qty($short->variation_id));
        $this->assertEquals($over_qty + 6, $this->qty($over->variation_id));
        // Items not counted / not changed keep their stock
        foreach ($others as $l) {
            $this->assertEquals($other_qty[$l->variation_id], $this->qty($l->variation_id));
        }

        // Shortage: a stock adjustment taken from the layers at the average cost
        $shortage = Transaction::find($count->shortage_transaction_id);
        $this->assertSame('stock_adjustment', $shortage->type);
        $this->assertSame('stock_count', $shortage->sub_type);
        $this->assertEqualsWithDelta(4 * $avg[$short->variation_id], (float) $shortage->final_total, 0.01);
        $this->assertEqualsWithDelta((float) $shortage->final_total, (float) $count->shortage_value, 0.0001);
        $this->assertEqualsWithDelta($short_qty - 4, $this->layers($this->location_id, $short->variation_id), 0.0001);

        // Surplus: a receipt valued at the average cost, which keeps the average unchanged
        $surplus = Transaction::find($count->surplus_transaction_id);
        $this->assertSame('opening_stock', $surplus->type);
        $this->assertSame('stock_count', $surplus->sub_type);
        $this->assertNull($surplus->opening_stock_product_id);
        $this->assertEqualsWithDelta(6 * $avg[$over->variation_id], (float) $surplus->final_total, 0.01);
        $purchase_line = PurchaseLine::where('transaction_id', $surplus->id)->first();
        $this->assertEquals(6, (float) $purchase_line->quantity);
        $this->assertEqualsWithDelta($avg[$over->variation_id], (float) $purchase_line->purchase_price, 0.0001);
        $after = $this->service->averageCosts($this->business_id, $this->location_id, [$over->variation_id]);
        $this->assertEqualsWithDelta($avg[$over->variation_id], $after[$over->variation_id], 0.0001);

        // Entries: shortage Dr 51107 / Cr 11505, surplus Dr 11505 / Cr 43502
        $map = $this->autoMappings($shortage->id);
        $this->assertCount(1, $map);
        $this->assertSame('auto_stock_count_shortage', $map->first()->type);
        $lines = $this->accountLines($map->first()->id);
        $this->assertEqualsWithDelta((float) $shortage->final_total, (float) $lines->where('gl_code', '51107')->where('type', 'debit')->sum('amount'), 0.01);
        $this->assertEqualsWithDelta((float) $shortage->final_total, (float) $lines->where('gl_code', '11505')->where('type', 'credit')->sum('amount'), 0.01);

        $map = $this->autoMappings($surplus->id);
        $this->assertCount(1, $map);
        $this->assertSame('auto_stock_count_surplus', $map->first()->type);
        $lines = $this->accountLines($map->first()->id);
        $this->assertEqualsWithDelta((float) $surplus->final_total, (float) $lines->where('gl_code', '11505')->where('type', 'debit')->sum('amount'), 0.01);
        $this->assertEqualsWithDelta((float) $surplus->final_total, (float) $lines->where('gl_code', '43502')->where('type', 'credit')->sum('amount'), 0.01);

        // The rules were created from the default chart, with their accounts
        $this->assertTrue(DB::table('accounting_mapping_setting_auto_migrations')->where('business_id', $this->business_id)
            ->where('type', 'stock_count_shortage')->where('active', 1)->exists());
        $this->assertSame('عجز جرد المخزون', DB::table('accounting_accounts')->where('business_id', $this->business_id)->where('gl_code', '51107')->value('name'));

        // An approved count is closed
        $this->expectException(\RuntimeException::class);
        $this->service->saveCounts($count, [$short->id => ['counted_qty' => '1']], $this->user->id);
    }

    public function test_cancel_restores_stock_and_removes_the_entries()
    {
        $count = $this->newCount();
        [$short, $over] = $this->consistentLines($count, 2)->all();
        $short_qty = $this->qty($short->variation_id);
        $over_qty = $this->qty($over->variation_id);
        $short_layers = $this->layers($this->location_id, $short->variation_id);

        $this->service->saveCounts($count, [
            $short->id => ['counted_qty' => (string) ($short_qty - 2)],
            $over->id => ['counted_qty' => (string) ($over_qty + 1)],
        ], $this->user->id);
        $this->service->approve($count, $this->user->id);
        AutoPostingEngine::flushQueue();
        $count->refresh();
        $shortage_id = $count->shortage_transaction_id;
        $surplus_id = $count->surplus_transaction_id;
        $this->assertCount(1, $this->autoMappings($shortage_id));

        try {
            $this->service->cancel($count, $this->user->id, '  ');
            $this->fail('a reason is required');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('stock_count.cancel_reason_required'), $e->getMessage());
        }

        $this->service->cancel($count, $this->user->id, 'phpunit cancel');
        AutoPostingEngine::flushQueue();
        $count->refresh();

        $this->assertSame(StockCount::STATUS_CANCELLED, $count->status);
        $this->assertSame('phpunit cancel', $count->cancel_reason);
        $this->assertEquals($short_qty, $this->qty($short->variation_id));
        $this->assertEquals($over_qty, $this->qty($over->variation_id));
        $this->assertEqualsWithDelta($short_layers, $this->layers($this->location_id, $short->variation_id), 0.0001);
        $this->assertNull(Transaction::find($shortage_id));
        $this->assertNull(Transaction::find($surplus_id));
        $this->assertSame(0, PurchaseLine::where('transaction_id', $surplus_id)->count());
        $this->assertCount(0, $this->autoMappings($shortage_id));
        $this->assertCount(0, $this->autoMappings($surplus_id));
        $this->assertTrue(DB::table('accounting_audit_logs')->where('business_id', $this->business_id)
            ->where('entity', 'stock_count')->where('entity_id', $count->id)->where('action', 'cancelled')->exists());
    }

    public function test_cancel_is_refused_when_the_surplus_was_used()
    {
        $count = $this->newCount();
        $over = $this->consistentLines($count, 1)->first();
        $this->service->saveCounts($count, [$over->id => ['counted_qty' => (string) ($this->qty($over->variation_id) + 3)]], $this->user->id);
        $this->service->approve($count, $this->user->id);
        $count->refresh();

        PurchaseLine::where('transaction_id', $count->surplus_transaction_id)->update(['quantity_sold' => 1]);

        try {
            $this->service->cancel($count, $this->user->id, 'phpunit');
            $this->fail('cancel must be refused');
        } catch (\RuntimeException $e) {
            $this->assertSame(__('stock_count.surplus_used'), $e->getMessage());
        }
        $this->assertSame(StockCount::STATUS_APPROVED, $count->fresh()->status);
        $this->assertNotNull(Transaction::find($count->surplus_transaction_id));
    }

    public function test_approval_is_refused_in_a_locked_period()
    {
        $month = $this->pastMonth();
        $count = $this->newCount('all', $month->copy()->addDays(10));
        $line = $this->consistentLines($count, 1)->first();
        $before = $this->qty($line->variation_id);
        $this->service->saveCounts($count, [$line->id => ['counted_qty' => (string) ($before - 1)]], $this->user->id);
        $this->lock($month);

        try {
            $this->service->approve($count, $this->user->id);
            $this->fail('approval must be refused');
        } catch (PeriodLockedException $e) {
            $this->assertTrue(true);
        }
        $this->assertSame(StockCount::STATUS_COUNTING, $count->fresh()->status);
        $this->assertEquals($before, $this->qty($line->variation_id));
    }

    public function test_a_count_without_variances_creates_no_documents()
    {
        $count = $this->newCount();
        $line = $this->consistentLines($count, 1)->first();
        $this->service->saveCounts($count, [$line->id => ['counted_qty' => (string) $this->qty($line->variation_id)]], $this->user->id);
        $this->service->approve($count, $this->user->id);
        $count->refresh();

        $this->assertSame(StockCount::STATUS_APPROVED, $count->status);
        $this->assertNull($count->shortage_transaction_id);
        $this->assertNull($count->surplus_transaction_id);
        $summary = $this->service->summary($count);
        $this->assertSame(1, $summary['matched_items']);
        $this->assertSame(1, $summary['counted']);

        // Only a running count can be deleted
        $this->expectException(\RuntimeException::class);
        $this->service->delete($count);
    }

    public function test_a_shortage_larger_than_the_stock_is_refused()
    {
        $count = $this->newCount();
        $line = $this->consistentLines($count, 1)->first();
        $before = $this->qty($line->variation_id);
        $this->service->saveCounts($count, [$line->id => ['counted_qty' => '0']], $this->user->id);
        // The stock was sold out after the count, the shortage can no longer be taken from the layers
        app(\App\Utils\ProductUtil::class)->decreaseProductQuantity($line->product_id, $line->variation_id, $this->location_id, 0);
        PurchaseLine::join('transactions as t', 't.id', '=', 'purchase_lines.transaction_id')
            ->where('t.business_id', $this->business_id)->where('t.location_id', $this->location_id)
            ->where('purchase_lines.variation_id', $line->variation_id)
            ->update(['purchase_lines.quantity_sold' => DB::raw('purchase_lines.quantity - purchase_lines.quantity_adjusted - purchase_lines.quantity_returned - purchase_lines.mfg_quantity_used')]);

        try {
            $this->service->approve($count, $this->user->id);
            $this->fail('approval must be refused');
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            $this->assertTrue(true);
        }
        $this->assertSame(StockCount::STATUS_COUNTING, $count->fresh()->status);
        $this->assertEquals($before, $this->qty($line->variation_id));
        $this->assertSame(0, Transaction::where('business_id', $this->business_id)->where('sub_type', 'stock_count')->where('ref_no', $count->ref_no)->count());
    }

    public function test_running_count_can_be_deleted_and_other_business_is_not_reachable()
    {
        $count = $this->newCount();
        $id = $count->id;
        $this->service->delete($count);
        $this->assertNull(StockCount::find($id));
        $this->assertSame(0, StockCountLine::where('stock_count_id', $id)->count());

        $other = $this->newCount();
        session(['user.business_id' => 0]);
        try {
            app(\App\Http\Controllers\StockCountController::class)->show($other->id);
            $this->fail('a count of another business must not be found');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertTrue(true);
        } finally {
            session(['user.business_id' => $this->business_id]);
        }
    }
    public function test_import_file_is_validated_and_creates_a_count()
    {
        $items = DB::table('variation_location_details as vld')
            ->join('variations as v', 'v.id', '=', 'vld.variation_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $this->business_id)->where('p.enable_stock', 1)
            ->where('vld.location_id', $this->location_id)->where('vld.qty_available', '>=', 50)
            ->whereNotNull('v.sub_sku')->where('v.sub_sku', '!=', '')
            ->orderBy('v.id')->limit(3)->get(['v.id', 'v.sub_sku', 'vld.qty_available']);
        if ($items->count() < 3) {
            $this->markTestSkipped('Not enough stock items');
        }
        [$a, $b, $c] = $items->all();

        // Errors: unknown code, text quantity, negative, unknown reason, empty code — all reported, nothing created
        $bad = $this->service->parseImportRows($this->business_id, [
            ['NO-SUCH-'.uniqid(), '', '', 5, '', ''],
            [$a->sub_sku, '', '', 'abc', '', ''],
            [$a->sub_sku, '', '', -1, '', ''],
            [$a->sub_sku, '', '', 3, 'no such reason', ''],
            ['', '', '', 4, '', ''],
        ]);
        $this->assertCount(5, $bad['errors']);
        $this->assertStringContainsString('2', $bad['errors'][0]); // row numbers start after the header

        // Valid: blank quantity skipped, the same item on two rows added up, reasons by label or code
        $ok = $this->service->parseImportRows($this->business_id, [
            [$a->sub_sku, 'x', 'Pc', (float) $a->qty_available - 2, __('stock_count.reason_damaged'), 'shelf 1'],
            [$b->sub_sku, '', '', '10', '', ''],
            [$b->sub_sku, '', '', 5.5, 'found', 'shelf 2'],
            [$c->sub_sku, '', '', '', '', ''],
            ['', '', '', '', '', ''],
        ]);
        $this->assertSame([], $ok['errors']);
        $this->assertSame(1, $ok['skipped']);
        $this->assertCount(2, $ok['rows']);
        $this->assertSame('damaged', $ok['rows'][$a->id]['reason']);
        $this->assertEquals(15.5, $ok['rows'][$b->id]['counted']);
        $this->assertSame('found', $ok['rows'][$b->id]['reason']);

        $count = $this->service->createFromImport($this->business_id, $this->user->id, [
            'location_id' => $this->location_id,
            'count_date' => Carbon::now()->format('Y-m-d H:i:s'),
            'notes' => 'phpunit import',
        ], $ok['rows']);

        $this->assertSame('manual', $count->scope_type);
        $lines = StockCountLine::where('stock_count_id', $count->id)->get()->keyBy('variation_id');
        $this->assertCount(2, $lines);
        $this->assertEquals(-2, (float) $lines[$a->id]->difference);
        $this->assertSame('shelf 1', $lines[$a->id]->note);
        $this->assertEquals(15.5 - $this->qty($b->id), (float) $lines[$b->id]->difference);

        $this->expectException(\RuntimeException::class);
        $this->service->createFromImport($this->business_id, $this->user->id, [
            'location_id' => $this->location_id, 'count_date' => Carbon::now()->format('Y-m-d H:i:s'),
        ], []);
    }

    public function test_import_template_lists_the_stock_items()
    {
        $rows = $this->service->templateRows($this->business_id);
        $this->assertNotEmpty($rows);
        $expected = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $this->business_id)->where('p.enable_stock', 1)
            ->whereIn('p.type', ['single', 'variable'])->whereNull('v.deleted_at')->count();
        $this->assertCount($expected, $rows);
        // Every template code is found again on import
        foreach ($rows as [$sku]) {
            $this->assertNotEmpty($this->service->findVariationByCode($this->business_id, $sku), "code $sku");
        }
    }
}
