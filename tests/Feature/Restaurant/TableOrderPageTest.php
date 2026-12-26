<?php

namespace Tests\Feature\Restaurant;

use App\Business;
use App\Restaurant\ResTable;
use App\Services\TableOrderService;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "Table orders" page of the sales menu, inside business 131 only; every test is rolled back.
 */
class TableOrderPageTest extends TestCase
{
    use DatabaseTransactions;

    const URL = '/modules/table-orders';

    protected $user;

    protected $table;

    protected $order;

    protected function setUp(): void
    {
        parent::setUp();
        // Read by the layout
        $_SERVER += ['HTTP_USER_AGENT' => 'phpunit', 'REMOTE_ADDR' => '127.0.0.1'];
        $this->user = User::where('business_id', 131)->find(339);
        $variation_id = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', 131)->whereNull('v.deleted_at')->value('v.id');
        $location_id = DB::table('business_locations')->where('business_id', 131)->value('id');
        if (empty($this->user) || empty($variation_id) || empty($location_id)) {
            $this->markTestSkipped('Business 131 not available');
        }
        $this->table = ResTable::create([
            'business_id' => 131, 'location_id' => $location_id, 'name' => 'phpunit', 'created_by' => $this->user->id,
        ]);
        $product = (string) Str::uuid();
        $this->order = app(TableOrderService::class)->create($this->user, [
            'uuid' => (string) Str::uuid(), 'location_id' => $location_id, 'table_id' => $this->table->id, 'source' => 'cashier',
            'lines' => [
                ['uuid' => $product, 'variation_id' => $variation_id, 'name' => 'phpunit <b>tea</b>', 'quantity' => 2, 'unit_price_inc_tax' => 10],
                ['uuid' => (string) Str::uuid(), 'parent_uuid' => $product, 'variation_id' => $variation_id, 'name' => 'phpunit sauce', 'quantity' => 1, 'unit_price_inc_tax' => 3],
            ],
        ]);
    }

    /** $module: the "Table orders" option of the business settings, set only in this session */
    protected function open(User $user, $url, $ajax = false, $module = true)
    {
        $business = Business::find(131);
        $modules = array_values(array_diff((array) $business->enabled_modules, ['table_orders']));
        $business->enabled_modules = $module ? array_merge($modules, ['table_orders']) : $modules;
        $session = [
            'user' => ['id' => $user->id, 'business_id' => 131, 'language' => 'ar', 'first_name' => 'phpunit', 'last_name' => '', 'surname' => '', 'email' => ''],
            'business' => $business,
            'currency' => ['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR', 'thousand_separator' => ',', 'decimal_separator' => '.'],
            'financial_year' => ['start' => '2026-01-01', 'end' => '2026-12-31'],
        ];

        return $this->actingAs($user)->withSession($session)
            ->get($url, $ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : []);
    }

    protected function rows(User $user, $query = '')
    {
        return collect($this->open($user, self::URL.'?draw=1&start=0&length=500&location_id='.$this->table->location_id.$query, true)
            ->assertStatus(200)->json('data'))->where('table_name', 'phpunit')->values();
    }

    public function test_page_and_menu_link()
    {
        $this->open($this->user, self::URL)->assertStatus(200)
            ->assertSee('table_orders_table', false)
            ->assertSee('طلبات الطاولات')
            ->assertDontSee('table_orders.subtitle');
    }

    public function test_hidden_unless_chosen_in_settings()
    {
        $this->open($this->user, self::URL, false, false)->assertStatus(403);
        $this->open($this->user, self::URL.'?draw=1&start=0&length=10', true, false)->assertStatus(403);
        $this->open($this->user, self::URL.'/'.$this->order->id, true, false)->assertStatus(403);

        $link = 'href="'.action([\App\Http\Controllers\Restaurant\TableOrderController::class, 'index']).'"';
        $this->open($this->user, '/sells', false, false)->assertStatus(200)->assertDontSee($link, false);
        $this->open($this->user, '/sells')->assertStatus(200)->assertSee($link, false);
    }

    public function test_list_and_filters()
    {
        $row = $this->rows($this->user)->sole();
        $this->assertEquals($this->order->order_no, $row['order_no']);
        $this->assertStringContainsString('23.00', $row['amount']);
        $this->assertStringContainsString('مفتوح', $row['status']);
        $this->assertCount(0, $this->rows($this->user, '&status=paid'));
        $this->assertCount(0, $this->rows($this->user, '&source=waiter'));
        $this->assertCount(1, $this->rows($this->user, '&status=open&source=cashier&start_date='.date('Y-m-d').'&end_date='.date('Y-m-d')));

        app(TableOrderService::class)->cancel($this->user, $this->order->id, 'test');
        $row = $this->rows($this->user)->sole();
        $this->assertStringContainsString('23.00', $row['amount']);
        $this->assertStringContainsString('ملغي', $row['status']);
    }

    public function test_details()
    {
        $service = app(TableOrderService::class);
        $service->startCheckout($this->user, $this->order->id);
        $service->close($this->user, $this->order->id, 'phpunit-1', $this->order->lines()->pluck('uuid')->all());

        $this->open($this->user, self::URL.'/'.$this->order->id, true)->assertStatus(200)
            ->assertSee('phpunit <b>tea</b>')
            ->assertSee('+ phpunit sauce')
            ->assertSee('phpunit-1')
            ->assertSee('الفاتورة لم تصل بعد')
            ->assertSee('فتح للدفع')
            ->assertDontSee('table_orders.');
    }

    public function test_access()
    {
        $user = User::find($this->user->replicate()->fill(['username' => 'phpunit'.Str::random(8)])->setRelations([])->save()
            ? User::where('business_id', 131)->max('id') : 0);
        $this->open($user, self::URL)->assertStatus(403);
        $this->open($user, self::URL.'/'.$this->order->id, true)->assertStatus(403);

        // Allowed to see sales, but in no branch
        $user->givePermissionTo('sell.view');
        $user = User::find($user->id);
        $this->assertCount(0, $this->rows($user));
        $this->open($user, self::URL.'/'.$this->order->id, true)->assertStatus(404);

        $user->givePermissionTo('location.'.$this->table->location_id);
        $this->assertCount(1, $this->rows(User::find($user->id)));
    }
}
