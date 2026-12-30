<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Uses the superadmin and user 339 of business 131; the changes are rolled back. */
class SuperadminHomeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // Read directly by the layout
        $_SERVER += ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'test'];
    }

    public function test_the_superadmin_opens_the_superadmin_dashboard()
    {
        $user = User::whereIn('username', explode(',', (string) config('constants.administrator_usernames')))->first();
        if (empty($user)) {
            $this->markTestSkipped('No superadmin user');
        }
        $this->actingAs($user);

        // The message of the previous page is not lost
        $this->withSession(['status' => 'kept', '_flash' => ['old' => [], 'new' => ['status']]])
            ->get('/home')->assertRedirect('/superadmin')->assertSessionHas('status', 'kept');
        $this->assertEquals($user->business_id, session('user.business_id'));
        $this->get('/superadmin')->assertOk();
    }

    public function test_other_users_open_the_home_page()
    {
        $user = User::where('business_id', 131)->find(339);
        if (empty($user)) {
            $this->markTestSkipped('Business 131 not available');
        }
        $this->actingAs($user)->get('/home')->assertOk();
    }
}
