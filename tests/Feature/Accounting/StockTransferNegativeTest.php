<?php

namespace Tests\Feature\Accounting;

use App\Business;
use App\Http\Controllers\StockTransferController;
use App\PurchaseLine;
use App\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Settings > products > "allow negative stock transfer": a transfer larger than the stock of the source
 * branch is refused without the setting, and recorded in full with it (source negative, destination
 * increased, the missing quantity settled by the next stock received in the source branch).
 */
class StockTransferNegativeTest extends AccountingTestCase
{
    protected $item;

    protected $from;

    protected $to;

    protected function setUp(): void
    {
        parent::setUp();

        // A stock item with stock rows in two branches of the business
        $row = DB::table('variation_location_details as a')
            ->join('variation_location_details as b', function ($j) {
                $j->on('b.variation_id', '=', 'a.variation_id')->on('b.location_id', '!=', 'a.location_id');
            })
            ->join('products as p', 'p.id', '=', 'a.product_id')
            ->where('p.business_id', $this->business_id)
            ->where('p.enable_stock', 1)
            ->where('a.qty_available', '>', 0)
            ->orderBy('a.qty_available')
            ->first(['a.product_id', 'a.variation_id', 'a.location_id as from_id', 'b.location_id as to_id']);
        if (empty($row)) {
            $this->markTestSkipped('No stock item in two branches');
        }
        $this->item = $row;
        $this->from = (int) $row->from_id;
        $this->to = (int) $row->to_id;
        StockTransferController::forgetNegativeStockSetting();
    }

    protected function tearDown(): void
    {
        StockTransferController::forgetNegativeStockSetting();
        parent::tearDown();
    }

    protected function setNegativeAllowed($allowed)
    {
        $business = Business::find($this->business_id);
        $settings = $business->common_settings ?: [];
        if ($allowed) {
            $settings['allow_negative_stock_transfer'] = 1;
        } else {
            unset($settings['allow_negative_stock_transfer']);
        }
        $business->common_settings = $settings;
        $business->save();
        StockTransferController::forgetNegativeStockSetting();
    }

    protected function qty($location_id)
    {
        return round((float) DB::table('variation_location_details')
            ->where('location_id', $location_id)->where('variation_id', $this->item->variation_id)->sum('qty_available'), 4);
    }

    /** Posts a completed transfer of $quantity through the controller; returns the flash status */
    protected function transfer($quantity, $ref)
    {
        $request = Request::create('/stock-transfers', 'POST', [
            'location_id' => $this->from,
            'transfer_location_id' => $this->to,
            'ref_no' => $ref,
            'transaction_date' => app(\App\Utils\Util::class)->format_date(now()->format('Y-m-d H:i:s'), true),
            'status' => 'completed',
            'additional_notes' => 'phpunit',
            'shipping_charges' => '0',
            'final_total' => (string) ($quantity * 10),
            'products' => [[
                'product_id' => $this->item->product_id,
                'variation_id' => $this->item->variation_id,
                'quantity' => (string) $quantity,
                'unit_price' => '10',
                'enable_stock' => 1,
            ]],
        ]);
        $request->setLaravelSession($this->app['session']->driver());
        $this->app->instance('request', $request);

        app(StockTransferController::class)->store($request);

        return session('status');
    }

    public function test_transfer_over_the_stock_is_refused_without_the_setting()
    {
        $this->setNegativeAllowed(false);
        $from_before = $this->qty($this->from);
        $to_before = $this->qty($this->to);
        $ref = 'PHPUNIT-NEG-'.uniqid();

        $status = $this->transfer($from_before + 25, $ref);

        $this->assertSame(0, $status['success']);
        $this->assertEquals($from_before, $this->qty($this->from));
        $this->assertEquals($to_before, $this->qty($this->to));
        $this->assertSame(0, Transaction::where('business_id', $this->business_id)->where('ref_no', $ref)->count());
    }

    public function test_transfer_over_the_stock_is_recorded_in_full_with_the_setting()
    {
        $this->setNegativeAllowed(true);
        $from_before = $this->qty($this->from);
        $to_before = $this->qty($this->to);
        $quantity = $from_before + 25;
        $ref = 'PHPUNIT-NEG-'.uniqid();

        $status = $this->transfer($quantity, $ref);

        $this->assertSame(1, $status['success'], $status['msg'] ?? '');
        // Source goes negative, destination receives the full quantity
        $this->assertEquals($from_before - $quantity, $this->qty($this->from));
        $this->assertLessThan(0, $this->qty($this->from));
        $this->assertEquals($to_before + $quantity, $this->qty($this->to));

        $sell = Transaction::where('business_id', $this->business_id)->where('ref_no', $ref)->where('type', 'sell_transfer')->first();
        $purchase = Transaction::where('transfer_parent_id', $sell->id)->where('type', 'purchase_transfer')->first();
        $this->assertSame('final', $sell->status);
        $this->assertSame('received', $purchase->status);
        $this->assertEquals($quantity, (float) PurchaseLine::where('transaction_id', $purchase->id)->sum('quantity'));

        // The whole quantity is mapped: from the source layers, the rest as oversold (purchase line 0)
        $sell_line_ids = DB::table('transaction_sell_lines')->where('transaction_id', $sell->id)->pluck('id');
        $mapped = DB::table('transaction_sell_lines_purchase_lines')->whereIn('sell_line_id', $sell_line_ids);
        $this->assertEqualsWithDelta($quantity, (float) (clone $mapped)->sum('quantity'), 0.0001);
        $oversold = (float) (clone $mapped)->where('purchase_line_id', 0)->sum('quantity');
        $this->assertGreaterThan(0, $oversold);

        // Stock received later in the source branch settles the oversold quantity
        $receipt = Transaction::create([
            'type' => 'opening_stock', 'status' => 'received', 'business_id' => $this->business_id,
            'location_id' => $this->from, 'transaction_date' => now(), 'final_total' => $oversold * 10,
            'total_before_tax' => $oversold * 10, 'payment_status' => 'paid', 'created_by' => $this->user->id,
        ]);
        $receipt->purchase_lines()->create([
            'product_id' => $this->item->product_id, 'variation_id' => $this->item->variation_id,
            'quantity' => $oversold + 5, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10,
            'pp_without_discount' => 10, 'item_tax' => 0,
        ]);
        app(\App\Utils\ProductUtil::class)->adjustStockOverSelling($receipt->fresh(['purchase_lines', 'purchase_lines.product']));

        $this->assertEqualsWithDelta(0, (float) DB::table('transaction_sell_lines_purchase_lines')
            ->whereIn('sell_line_id', $sell_line_ids)->where('purchase_line_id', 0)->sum('quantity'), 0.0001);
    }

    public function test_transfer_within_the_stock_is_unchanged_by_the_setting()
    {
        $this->setNegativeAllowed(true);
        $from_before = $this->qty($this->from);
        $to_before = $this->qty($this->to);
        $ref = 'PHPUNIT-NEG-'.uniqid();

        $status = $this->transfer(1, $ref);

        $this->assertSame(1, $status['success'], $status['msg'] ?? '');
        $this->assertEquals($from_before - 1, $this->qty($this->from));
        $this->assertEquals($to_before + 1, $this->qty($this->to));
        $sell = Transaction::where('business_id', $this->business_id)->where('ref_no', $ref)->where('type', 'sell_transfer')->first();
        $sell_line_ids = DB::table('transaction_sell_lines')->where('transaction_id', $sell->id)->pluck('id');
        $this->assertEquals(0, (float) DB::table('transaction_sell_lines_purchase_lines')
            ->whereIn('sell_line_id', $sell_line_ids)->where('purchase_line_id', 0)->sum('quantity'));
    }
}
