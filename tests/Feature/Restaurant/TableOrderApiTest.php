<?php

namespace Tests\Feature\Restaurant;

use App\Restaurant\ResTable;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Table orders API, inside business 131 only; every test is rolled back.
 */
class TableOrderApiTest extends TestCase
{
    use DatabaseTransactions;

    const URL = '/connector/api/table-orders';

    protected $business_id = 131;

    protected $user;

    protected $table;

    protected $variation_id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::where('business_id', $this->business_id)->find(339);
        $this->variation_id = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $this->business_id)->whereNull('v.deleted_at')->value('v.id');
        $location_id = DB::table('business_locations')->where('business_id', $this->business_id)->value('id');
        if (empty($this->user) || empty($this->variation_id) || empty($location_id)) {
            $this->markTestSkipped('Business 131 not available');
        }
        $this->table = ResTable::create([
            'business_id' => $this->business_id, 'location_id' => $location_id, 'name' => 'phpunit', 'created_by' => $this->user->id,
        ]);
        Passport::actingAs($this->user);
    }

    protected function line($price = 10, $quantity = 1, $extra = [])
    {
        return $extra + [
            'uuid' => (string) Str::uuid(), 'variation_id' => $this->variation_id,
            'quantity' => $quantity, 'unit_price_inc_tax' => $price,
        ];
    }

    protected function payload($lines, $extra = [])
    {
        return $extra + [
            'uuid' => (string) Str::uuid(), 'location_id' => $this->table->location_id,
            'table_id' => $this->table->id, 'source' => 'waiter', 'lines' => $lines,
        ];
    }

    protected function order($lines = null)
    {
        return $this->postJson(self::URL, $this->payload($lines ?: [$this->line()]))->assertOk()->json('data');
    }

    /** Another active user of the same business, with access to $locations only */
    protected function colleague($locations)
    {
        $user = $this->user->replicate();
        $user->username = 'phpunit'.Str::random(8);
        $user->save();
        $user = User::find($user->id);
        foreach ($locations as $id) {
            \Spatie\Permission\Models\Permission::findOrCreate('location.'.$id, 'web');
            $user->givePermissionTo('location.'.$id);
        }

        return $user;
    }

    public function test_totals_are_calculated_from_items_and_add_ons()
    {
        $a = $this->line(10, 2);
        $b = $this->line(20, 1);
        // The same add-on on two items is counted once for each
        $order = $this->order([
            $this->line(3, 1, ['parent_uuid' => $a['uuid']]), $a, $b, $this->line(3, 1, ['parent_uuid' => $b['uuid']]),
        ]);

        $this->assertEquals(40, $order['products_total']);
        $this->assertEquals(6, $order['addons_total']);
        $this->assertEquals(46, $order['total']);
        $this->assertSame('open', $order['status']);
        $this->assertSame($this->user->id, $order['waiter_id']);
        $this->assertCount(4, $order['lines']);

        $list = $this->getJson(self::URL.'?location_id='.$this->table->location_id)->assertOk()->json('data');
        $this->assertContains($order['id'], array_column($list, 'id'));
    }

    public function test_a_repeated_request_changes_nothing()
    {
        $payload = $this->payload([$this->line(10)]);
        $first = $this->postJson(self::URL, $payload)->assertOk()->json('data');
        $again = $this->postJson(self::URL, $payload)->assertOk()->json('data');
        $this->assertSame($first, $again);

        $added = ['lines' => [$this->line(5)]];
        $one = $this->postJson(self::URL."/{$first['id']}/lines", $added)->assertOk()->json('data');
        $two = $this->postJson(self::URL."/{$first['id']}/lines", $added)->assertOk()->json('data');
        $this->assertEquals(15, $two['total']);
        $this->assertSame($one['version'], $two['version']);
    }

    public function test_one_open_order_per_table_and_numbers_continue()
    {
        $first = $this->order();
        $this->postJson(self::URL, $this->payload([$this->line()]))->assertStatus(409)
            ->assertJsonPath('error.code', 'table_has_order')->assertJsonPath('data.id', $first['id']);

        $this->postJson(self::URL."/{$first['id']}/cancel", ['reason' => 'x'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame($first['order_no'] + 1, $this->order()['order_no']);
    }

    public function test_removing_the_last_item_cancels_the_order()
    {
        $a = $this->line(10);
        $b = $this->line(20);
        $order = $this->order([$a, $this->line(2, 1, ['parent_uuid' => $a['uuid']]), $b]);
        $url = self::URL."/{$order['id']}/lines/";

        // The add-on goes with its item
        $left = $this->deleteJson($url.$a['uuid'])->assertOk()->json('data');
        $this->assertEquals(20, $left['total']);
        $this->assertCount(1, $left['lines']);
        $this->deleteJson($url.$b['uuid'])->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_checkout_locks_the_order_until_released_or_expired()
    {
        $order = $this->order();
        $url = self::URL."/{$order['id']}";
        $this->postJson("$url/checkout")->assertOk()->assertJsonPath('data.in_checkout', true);

        Passport::actingAs($this->colleague([$this->table->location_id]));
        $this->postJson("$url/lines", ['lines' => [$this->line()]])->assertStatus(409)->assertJsonPath('error.code', 'in_checkout');
        $this->deleteJson("$url/lines/{$order['lines'][0]['uuid']}")->assertStatus(409);
        $this->postJson("$url/checkout")->assertStatus(409);
        $this->deleteJson("$url/checkout")->assertStatus(409);
        $this->postJson("$url/cancel")->assertStatus(409);

        Passport::actingAs($this->user);
        $this->deleteJson("$url/checkout")->assertOk()->assertJsonPath('data.in_checkout', false);
        $this->postJson("$url/lines", ['lines' => [$this->line()]])->assertOk();

        $this->postJson("$url/checkout")->assertOk();
        $this->travel(11)->minutes();
        $this->postJson("$url/lines", ['lines' => [$this->line()]])->assertOk();
    }

    public function test_payment_closes_the_order_and_keeps_items_that_were_not_paid()
    {
        $order = $this->order([$this->line(10)]);
        $url = self::URL."/{$order['id']}";
        $paid = [$order['lines'][0]['uuid']];
        $late = $this->line(7);
        $this->postJson("$url/lines", ['lines' => [$late]])->assertOk();

        // The invoice was printed before the waiter added an item
        $left = $this->postJson("$url/close", ['invoice_no' => 'PU-1', 'line_uuids' => $paid])->assertOk()->json('data');
        $this->assertSame('open', $left['status']);
        $this->assertEquals(7, $left['total']);

        $this->postJson("$url/close", ['invoice_no' => 'PU-2', 'line_uuids' => $paid])->assertStatus(409)
            ->assertJsonPath('error.code', 'already_billed');
        // Sent again after a lost connection
        $this->postJson("$url/close", ['invoice_no' => 'PU-1', 'line_uuids' => $paid])->assertOk()->assertJsonPath('data.version', $left['version']);

        $done = $this->postJson("$url/close", ['invoice_no' => 'PU-2', 'line_uuids' => [$late['uuid']]])->assertOk()->json('data');
        $this->assertSame('paid', $done['status']);
        $this->assertEquals(17, $done['total']);
        $this->postJson("$url/lines", ['lines' => [$this->line()]])->assertStatus(409)->assertJsonPath('error.code', 'closed');
        $this->order();
    }

    public function test_taking_a_table()
    {
        $id = $this->postJson(self::URL, $this->payload([$this->line()], ['source' => 'cashier']))->assertOk()
            ->assertJsonPath('data.waiter_id', null)->json('data.id');

        $waiter = $this->colleague([$this->table->location_id]);
        Passport::actingAs($waiter);
        $this->postJson(self::URL."/$id/take")->assertOk()->assertJsonPath('data.waiter_id', $waiter->id);
        Passport::actingAs($this->user);
        $this->postJson(self::URL."/$id/take")->assertStatus(409)->assertJsonPath('error.code', 'taken');
    }

    public function test_events_say_who_made_the_change()
    {
        $socket = $this->spy(\App\Services\SocketService::class);
        $id = $this->postJson(self::URL, $this->payload([$this->line()], ['source' => 'cashier']))->assertOk()->json('data.id');

        $waiter = $this->colleague([$this->table->location_id]);
        Passport::actingAs($waiter);
        $this->postJson(self::URL."/$id/take")->assertOk();

        $socket->shouldHaveReceived('toLocation')->withArgs(function ($location, $event, $data) use ($id) {
            return $event === 'order.created' && $data['order_id'] == $id && $data['by'] === $this->user->id;
        });
        $socket->shouldHaveReceived('toLocation')->withArgs(function ($location, $event, $data) use ($id, $waiter) {
            return $event === 'order.updated' && $data['action'] === 'taken' && $data['by'] === $waiter->id;
        });
    }

    public function test_access_and_invalid_data()
    {
        $order = $this->order();
        $url = self::URL."/{$order['id']}";

        // No access to the branch
        Passport::actingAs($this->colleague([]));
        $this->getJson($url)->assertStatus(403);
        $this->getJson(self::URL.'?location_id='.$this->table->location_id)->assertStatus(403);
        $this->postJson("$url/cancel")->assertStatus(403);
        Passport::actingAs($this->user);

        $this->postJson("$url/lines", ['lines' => [$this->line(1, 1, ['variation_id' => 999999999])]])->assertStatus(422);
        $this->postJson("$url/lines", ['lines' => [$this->line(1, 1, ['parent_uuid' => (string) Str::uuid()])]])->assertStatus(422);
        $this->postJson("$url/lines", ['lines' => [$this->line(-1)]])->assertStatus(422);
        $this->postJson("$url/lines", ['lines' => [$this->line(1, 0)]])->assertStatus(422);

        // An order that is not of this business
        DB::table('table_orders')->where('id', $order['id'])->update(['business_id' => 0]);
        $this->getJson($url)->assertStatus(404);
        $this->postJson("$url/cancel")->assertStatus(404);
    }

    public function test_orders_do_not_touch_stock_or_sales()
    {
        $count = DB::table('transactions')->where('business_id', $this->business_id)->count();
        $stock = DB::table('variation_location_details')->where('variation_id', $this->variation_id)->sum('qty_available');
        $order = $this->order();
        $this->postJson(self::URL."/{$order['id']}/close", ['invoice_no' => 'PU-1', 'line_uuids' => [$order['lines'][0]['uuid']]])->assertOk();

        $this->assertSame($count, DB::table('transactions')->where('business_id', $this->business_id)->count());
        $this->assertEquals($stock, DB::table('variation_location_details')->where('variation_id', $this->variation_id)->sum('qty_available'));
    }
}
