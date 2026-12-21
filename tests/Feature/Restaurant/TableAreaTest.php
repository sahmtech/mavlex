<?php

namespace Tests\Feature\Restaurant;

use App\Restaurant\ResTable;
use App\Restaurant\ResTableArea;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Passport\Passport;
use Tests\TestCase;

/** With user 339 of business 131 and its branches 206 and 211; every test is rolled back. */
class TableAreaTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::where('business_id', 131)->find(339);
        if (empty($this->user)) {
            $this->markTestSkipped('Business 131 not available');
        }
        $_SERVER['HTTP_USER_AGENT'] = 'phpunit';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    }

    protected function web()
    {
        $user = $this->user;

        return $this->actingAs($user, 'web')->withSession([
            'user' => ['id' => $user->id, 'business_id' => $user->business_id, 'language' => 'ar', 'first_name' => 'phpunit', 'last_name' => '', 'surname' => '', 'email' => ''],
            'business' => $user->business, 'currency' => ['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR', 'thousand_separator' => ',', 'decimal_separator' => '.'],
            'financial_year' => ['start' => '2026-01-01', 'end' => '2026-12-31'],
        ]);
    }

    protected function area($location_id = 206, $name = 'phpunit hall')
    {
        $this->web()->postJson('/modules/table-areas', ['location_id' => $location_id, 'name_ar' => $name, 'name_en' => 'phpunit Hall'])
            ->assertOk()->assertJson(['success' => true]);

        return ResTableArea::where('business_id', 131)->where('name_ar', $name)->latest('id')->firstOrFail();
    }

    public function test_an_area_is_added_and_listed_in_its_branch()
    {
        $area = $this->area();
        $this->assertSame(206, (int) $area->location_id);
        $this->assertSame('phpunit Hall', $area->name_en);

        $this->web()->getJson('/modules/table-areas?for_location=206')->assertOk()->assertJsonFragment([(string) $area->id => 'phpunit hall']);
        $this->assertArrayNotHasKey($area->id, $this->web()->getJson('/modules/table-areas?for_location=211')->json());

        $this->web()->get('/modules/tables')->assertOk()->assertSee(__('restaurant.areas'));
        $this->web()->get('/modules/table-areas/create')->assertOk()->assertSee('name_ar', false);
        $this->web()->get('/modules/table-areas/'.$area->id.'/edit')->assertOk()->assertSee('phpunit hall');
    }

    public function test_the_arabic_name_and_a_branch_of_the_business_are_required()
    {
        $this->web()->postJson('/modules/table-areas', ['location_id' => 206])->assertStatus(422)->assertJsonValidationErrors('name_ar');

        // A branch id that is not of this business
        $this->web()->postJson('/modules/table-areas', ['location_id' => 999999999, 'name_ar' => 'x'])->assertStatus(422)->assertJsonValidationErrors('location_id');
    }

    public function test_a_new_table_takes_an_area_of_its_branch()
    {
        $hall = $this->area(206);
        $other = $this->area(211, 'phpunit terrace');

        // The branch has areas: one must be chosen
        $this->web()->postJson('/modules/tables', ['location_id' => 206, 'name' => 'phpunit T1'])
            ->assertOk()->assertJson(['success' => false, 'msg' => __('restaurant.choose_area')]);

        // An area of another branch is refused
        $this->web()->postJson('/modules/tables', ['location_id' => 206, 'name' => 'phpunit T1', 'area_id' => $other->id])
            ->assertOk()->assertJson(['success' => false, 'msg' => __('restaurant.area_not_in_branch')]);

        $this->web()->postJson('/modules/tables', ['location_id' => 206, 'name' => 'phpunit T1', 'area_id' => $hall->id])
            ->assertOk()->assertJson(['success' => true]);
        $table = ResTable::where('business_id', 131)->where('name', 'phpunit T1')->firstOrFail();
        $this->assertSame($hall->id, (int) $table->area_id);

        // The list shows the area
        $row = collect($this->web()->getJson('/modules/tables?draw=1&start=0&length=500', ['X-Requested-With' => 'XMLHttpRequest'])->json('data'))
            ->firstWhere('name', 'phpunit T1');
        $this->assertSame('phpunit hall', $row['area']);
    }

    public function test_a_branch_without_areas_keeps_working_as_before()
    {
        ResTableArea::where('business_id', 131)->where('location_id', 211)->delete();

        $this->web()->postJson('/modules/tables', ['location_id' => 211, 'name' => 'phpunit T2'])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertNull(ResTable::where('business_id', 131)->where('name', 'phpunit T2')->value('area_id'));
    }

    public function test_the_area_of_a_table_is_changed_in_its_edit()
    {
        $hall = $this->area(206);
        $garden = $this->area(206, 'phpunit garden');
        $table = ResTable::create(['business_id' => 131, 'location_id' => 206, 'area_id' => $hall->id, 'name' => 'phpunit T3']);

        $this->web()->get('/modules/tables/'.$table->id.'/edit', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('phpunit garden');

        $this->web()->putJson('/modules/tables/'.$table->id, ['name' => 'phpunit T3', 'description' => '', 'area_id' => $garden->id], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame($garden->id, (int) $table->fresh()->area_id);
    }

    public function test_an_area_with_tables_is_neither_deleted_nor_moved()
    {
        $hall = $this->area(206);
        $table = ResTable::create(['business_id' => 131, 'location_id' => 206, 'area_id' => $hall->id, 'name' => 'phpunit T4']);

        $this->web()->deleteJson('/modules/table-areas/'.$hall->id)->assertOk()->assertJson(['success' => false, 'msg' => __('restaurant.area_has_tables')]);
        $this->web()->putJson('/modules/table-areas/'.$hall->id, ['location_id' => 211, 'name_ar' => 'phpunit hall'])
            ->assertOk()->assertJson(['success' => false]);
        $this->assertNotNull($hall->fresh());

        $table->delete();
        $this->web()->deleteJson('/modules/table-areas/'.$hall->id)->assertOk()->assertJson(['success' => true]);
        $this->assertNull(ResTableArea::find($hall->id));
    }

    public function test_an_area_of_another_business_cannot_be_reached()
    {
        $foreign = ResTableArea::create(['business_id' => 999999999, 'location_id' => 206, 'name_ar' => 'phpunit foreign']);

        $this->web()->get('/modules/table-areas/'.$foreign->id.'/edit')->assertNotFound();
        $this->web()->deleteJson('/modules/table-areas/'.$foreign->id)->assertNotFound();
        $this->web()->postJson('/modules/tables', ['location_id' => 206, 'name' => 'phpunit T5', 'area_id' => $foreign->id])
            ->assertOk()->assertJson(['success' => false]);
        $this->assertArrayNotHasKey($foreign->id, $this->web()->getJson('/modules/table-areas?for_location=206')->json());
    }

    public function test_the_apps_get_the_area_of_each_table()
    {
        // Made directly: a web request before an API call leaves no session store
        $hall = ResTableArea::create(['business_id' => 131, 'location_id' => 206, 'name_ar' => 'phpunit hall', 'name_en' => 'phpunit Hall']);
        $table = ResTable::create(['business_id' => 131, 'location_id' => 206, 'area_id' => $hall->id, 'name' => 'phpunit T6']);

        Passport::actingAs($this->user);
        $row = collect($this->getJson('/connector/api/table?location_id=206')->assertOk()->json('data'))->firstWhere('id', $table->id);
        $this->assertSame($hall->id, (int) $row['area_id']);
        $this->assertSame('phpunit hall', $row['area']['name_ar']);
        $this->assertSame('phpunit Hall', $row['area']['name_en']);
    }
}
