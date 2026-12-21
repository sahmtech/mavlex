<?php

namespace Tests\Feature\Support;

use App\Services\SocketService;
use App\Services\SupportTicketService;
use App\SupportAgent;
use App\SupportTicket;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\TestCase;

/** Inside business 131 only; every test is rolled back, no mail or file leaves the test. */
class SupportTicketTest extends TestCase
{
    use DatabaseTransactions;

    const URL = '/connector/api/support';

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::where('business_id', 131)->find(339);
        if (empty($this->user)) {
            $this->markTestSkipped('Business 131 not available');
        }
        // The layout of the pages reads them directly
        $_SERVER['HTTP_USER_AGENT'] = 'phpunit';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        Storage::fake('local');
        Storage::fake('support');
        Mail::fake();
        Passport::actingAs($this->user);
    }

    protected function colleague()
    {
        $user = $this->user->replicate();
        $user->username = 'phpunit'.Str::random(8);
        $user->save();

        return User::find($user->id);
    }

    protected function ticket($extra = [])
    {
        return $this->postJson(self::URL.'/tickets', $extra + [
            'uuid' => (string) Str::uuid(), 'subject' => 'phpunit printer', 'message' => 'It does not print',
        ])->assertOk()->json('data');
    }

    protected function staffReply($id, $text = 'Restart it')
    {
        return app(SupportTicketService::class)->reply(SupportTicket::find($id), $this->user, ['message' => $text], [], true);
    }

    protected function web($user)
    {
        return $this->actingAs($user, 'web')->withSession([
            'user' => ['id' => $user->id, 'business_id' => $user->business_id, 'language' => 'ar', 'first_name' => 'phpunit', 'last_name' => '', 'surname' => '', 'email' => ''],
            'business' => $user->business, 'currency' => ['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR', 'thousand_separator' => ',', 'decimal_separator' => '.'],
            'financial_year' => ['start' => '2026-01-01', 'end' => '2026-12-31'],
        ]);
    }

    public function test_a_ticket_is_opened_once_with_the_data_of_the_device()
    {
        $uuid = (string) Str::uuid();
        $context = ['app_version' => '9.9', 'secret' => 'x'];
        $ticket = $this->ticket(['uuid' => $uuid, 'context' => $context]);
        $again = $this->ticket(['uuid' => $uuid, 'context' => $context]);

        $this->assertSame($ticket['id'], $again['id']);
        $this->assertCount(1, $again['messages']);
        $this->assertSame('open', $ticket['status']);
        $saved = SupportTicket::find($ticket['id']);
        $this->assertSame('cashier', $saved->source);
        $this->assertSame('9.9', $saved->context['app_version']);
        $this->assertArrayNotHasKey('secret', $saved->context);
        $this->assertTrue($saved->awaiting_support);
    }

    public function test_a_repeated_message_is_saved_once()
    {
        $id = $this->ticket()['id'];
        $message = ['uuid' => (string) Str::uuid(), 'message' => 'Hello'];
        $first = $this->postJson(self::URL."/tickets/$id/messages", $message)->assertOk()->json('data.messages');
        $second = $this->postJson(self::URL."/tickets/$id/messages", $message)->assertOk()->json('data.messages');
        $this->assertCount(1, $first);
        $this->assertSame($first, $second);
        $this->assertSame(2, SupportTicket::find($id)->messages()->count());
        $this->postJson(self::URL."/tickets/$id/messages", ['uuid' => (string) Str::uuid()])->assertStatus(422);
    }

    public function test_all_users_of_the_business_see_the_ticket_and_others_do_not()
    {
        $mine = $this->ticket()['id'];
        $other = SupportTicket::create(['ticket_no' => 'TMP-x', 'business_id' => 999999999, 'created_by' => $this->user->id, 'subject' => 'x']);

        Passport::actingAs($this->colleague());
        $ids = array_column($this->getJson(self::URL.'/tickets?per_page=100')->assertOk()->json('data'), 'id');
        $this->assertContains($mine, $ids);
        $this->assertNotContains($other->id, $ids);
        $this->getJson(self::URL."/tickets/$mine")->assertOk();
        $this->getJson(self::URL."/tickets/{$other->id}")->assertNotFound();
        $this->postJson(self::URL."/tickets/{$other->id}/messages", ['uuid' => (string) Str::uuid(), 'message' => 'x'])->assertNotFound();
        $this->postJson(self::URL."/tickets/{$other->id}/read", ['message_id' => 1])->assertNotFound();
    }

    public function test_unread_replies_are_counted_for_each_user()
    {
        $before = $this->getJson(self::URL.'/unread')->json('data.count');
        $id = $this->ticket()['id'];
        $reply = $this->staffReply($id);
        $this->assertFalse(SupportTicket::find($id)->awaiting_support);
        $this->assertSame($before + 1, $this->getJson(self::URL.'/unread')->json('data.count'));
        $this->assertSame(1, $this->getJson(self::URL."/tickets/$id")->json('data.unread'));

        $this->postJson(self::URL."/tickets/$id/read", ['message_id' => $reply->id])->assertOk()->assertJsonPath('data.count', $before);
        // An older mark does not bring the reply back
        $this->postJson(self::URL."/tickets/$id/read", ['message_id' => $reply->id - 1])->assertJsonPath('data.count', $before);

        Passport::actingAs($this->colleague());
        $this->assertSame(1, $this->getJson(self::URL."/tickets/$id")->json('data.unread'));
    }

    public function test_a_solved_ticket_is_closed_after_three_days_and_a_reply_opens_it()
    {
        $service = app(SupportTicketService::class);
        $old = SupportTicket::find($this->ticket()['id']);
        $recent = SupportTicket::find($this->ticket()['id']);
        $service->changeStatus($old, 'resolved', $this->user);
        $service->changeStatus($recent, 'resolved', $this->user);
        $old->update(['resolved_at' => now()->subDays(3)->subMinute()]);
        $recent->update(['resolved_at' => now()->subDays(3)->addMinutes(5)]);

        $this->artisan('support:close-resolved')->assertExitCode(0);
        $this->assertSame('closed', $old->refresh()->status);
        $this->assertSame('resolved', $recent->refresh()->status);

        $this->postJson(self::URL."/tickets/{$old->id}/messages", ['uuid' => (string) Str::uuid(), 'message' => 'Again'])
            ->assertOk()->assertJsonPath('data.status', 'open');
        $old->refresh();
        $this->assertNull($old->resolved_at);
        $this->assertTrue($old->awaiting_support);
        // The answer of the team leaves a solved ticket solved
        $this->staffReply($recent->id);
        $this->assertSame('resolved', $recent->refresh()->status);
    }

    public function test_only_safe_files_are_accepted_and_the_business_downloads_them()
    {
        $send = fn ($file) => $this->post(self::URL.'/tickets', [
            'uuid' => (string) Str::uuid(), 'subject' => 'phpunit file', 'attachments' => [$file],
        ], ['Accept' => 'application/json']);

        // A real file: the fake one takes its type from its name
        $path = tempnam(sys_get_temp_dir(), 'phpunit');
        file_put_contents($path, '<html><script>1</script></html>');
        $send(UploadedFile::fake()->createWithContent('run.exe', 'plain text'))->assertStatus(422);
        $send(new UploadedFile($path, 'page.png', null, null, true))->assertStatus(422);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $file = $send(UploadedFile::fake()->createWithContent('screen.png', $png))->assertOk()->json('data.messages.0.attachments.0');
        $this->assertTrue($file['is_image']);
        $this->get(self::URL.'/attachments/'.$file['id'])->assertOk()->assertDownload('screen.png');
        $path = DB::table('support_ticket_attachments')->where('id', $file['id'])->value('path');
        Storage::disk('local')->assertMissing($path);
        // A file of the old folder still opens
        Storage::disk('local')->put($path, 'old');
        Storage::disk('support')->delete($path);
        $this->get(self::URL.'/attachments/'.$file['id'])->assertOk();

        DB::table('support_tickets')->where('subject', 'phpunit file')->update(['business_id' => 999999999]);
        $this->get(self::URL.'/attachments/'.$file['id'])->assertNotFound();
    }

    public function test_events_carry_ids_only_to_the_business_and_the_team()
    {
        Http::fake();
        config(['socket.url' => 'http://socket.test', 'socket.secret' => str_repeat('s', 40)]);
        // Events wait for the commit, and the test itself is a transaction that never commits
        $sent = [];
        $this->mock(SocketService::class, function ($mock) use (&$sent) {
            $mock->shouldReceive('toBusiness')->andReturnUsing(function ($id, $event, $data) use (&$sent) {
                $sent[] = ['business:'.$id, $event, $data];
            });
            $mock->shouldReceive('toSupport')->andReturnUsing(function ($event, $data) use (&$sent) {
                $sent[] = ['support', $event, $data];
            });
        });
        $ticket = $this->ticket();
        $data = ['ticket_id' => $ticket['id'], 'type' => 'created', 'message_id' => $ticket['messages'][0]['id'], 'by_support' => false];
        $this->assertEquals([['business:131', 'support.ticket', $data], ['support', 'support.ticket', $data]], $sent);
    }

    public function test_the_admin_of_a_business_is_not_a_support_employee()
    {
        // This user has every role permission of the business
        $this->assertTrue($this->user->can('anything'));
        $id = $this->ticket()['id'];
        $this->assertFalse(SupportAgent::allows($this->user));
        $this->web($this->user)->get('/superadmin/support-tickets')->assertForbidden();
        $this->web($this->user)->get("/superadmin/support-tickets/$id")->assertForbidden();
        $this->web($this->user)->post('/superadmin/support-tickets/agents', ['agents' => [$this->user->id]])->assertForbidden();
        $this->web($this->user)->get("/support/$id")->assertOk()->assertSee('It does not print');
    }

    public function test_the_superadmin_chooses_employees_who_see_the_tickets_only()
    {
        $id = $this->ticket(['context' => ['app_version' => '9.9.1']])['id'];
        $agent = $this->colleague();
        config(['constants.administrator_usernames' => $this->user->username]);

        $this->web($this->user)->get('/superadmin/support-tickets/assign')->assertOk()->assertSee($agent->username);
        $this->web($this->user)->post('/superadmin/support-tickets/agents', ['agents' => [$agent->id, 999999999]])->assertRedirect();
        $this->assertTrue(SupportAgent::allows($agent));
        $this->assertFalse(SupportAgent::where('user_id', 999999999)->exists());

        $this->web($agent)->get('/superadmin/support-tickets')->assertOk()->assertSee('phpunit printer');
        $this->web($agent)->get("/superadmin/support-tickets/$id")->assertOk()->assertSee('9.9.1');
        $this->web($agent)->post("/superadmin/support-tickets/$id/reply", ['message' => 'From support'])->assertRedirect();
        $this->web($agent)->post("/superadmin/support-tickets/$id/status", ['status' => 'resolved'])->assertRedirect();
        $this->assertNotNull(SupportTicket::find($id)->resolved_at);
        $this->assertEquals(1, SupportTicket::find($id)->messages()->where('body', 'From support')->value('is_staff'));
        foreach (['departments', 'assign'] as $page) {
            $this->web($agent)->get("/superadmin/support-tickets/$page")->assertForbidden();
        }
        $this->web($agent)->get('/superadmin')->assertForbidden();
        $this->web($agent)->get('/superadmin/business')->assertForbidden();

        $this->web($this->user)->post('/superadmin/support-tickets/agents', [])->assertRedirect();
        $this->assertFalse(SupportAgent::allows($agent));
    }

    public function test_the_socket_token_names_the_support_team()
    {
        config(['socket.secret' => str_repeat('s', 40)]);
        $claims = function ($user) {
            $token = app(SocketService::class)->token($user)['token'];

            return json_decode(base64_decode(strtr(explode('.', $token)[0], '-_', '+/')), true);
        };
        $this->assertFalse($claims($this->user)['support']);
        SupportAgent::create(['user_id' => $this->user->id]);
        $this->assertTrue($claims($this->user)['support']);
    }

    public function test_the_open_page_receives_only_what_is_new()
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
        $ticket = $this->ticket();
        $id = $ticket['id'];
        $last = $ticket['messages'][0]['id'];
        $before = $this->web($this->user)->getJson('/support/live')->assertOk()->assertJsonPath('team', false)->json('unread');
        $reply = $this->staffReply($id, '<b>Restart</b>');

        $hidden = $this->web($this->user)->get("/support/$id?after_id=$last&seen=0", $ajax)->assertOk()->json();
        $this->assertStringContainsString('data-id="'.$reply->id.'"', $hidden['html']);
        $this->assertStringContainsString('&lt;b&gt;Restart', $hidden['html']);
        $this->assertStringNotContainsString('It does not print', $hidden['html']);
        $this->assertSame($before + 1, $this->web($this->user)->getJson('/support/live')->json('unread'));
        $this->web($this->user)->get('/support')->assertOk()->assertSee('data-support-live', false)->assertSee('id="support-list"', false);

        $this->assertSame('', $this->web($this->user)->get("/support/$id?after_id={$reply->id}&seen=1", $ajax)->json('html'));
        $this->assertSame($before, $this->web($this->user)->getJson('/support/live')->json('unread'));

        $message = ['uuid' => (string) Str::uuid(), 'message' => 'Thanks'];
        $this->web($this->user)->post("/support/$id/reply", $message, $ajax)->assertOk()->assertJsonPath('status', 'open');
        $this->web($this->user)->post("/support/$id/reply", $message, $ajax)->assertOk();
        $this->assertSame(3, SupportTicket::find($id)->messages()->count());
        $this->web($this->user)->post("/support/$id/reply", [], $ajax)->assertStatus(422);
    }

    public function test_the_team_list_shows_who_waits_for_an_answer()
    {
        config(['constants.administrator_usernames' => $this->user->username]);
        $waiting = $this->ticket(['subject' => 'phpunit waiting']);
        $answered = $this->ticket(['subject' => 'phpunit answered']);
        $live = $this->web($this->user)->getJson('/support/live')->assertJsonPath('team', true)->json('awaiting');
        $this->staffReply($answered['id']);
        $this->assertSame($live - 1, $this->web($this->user)->getJson('/support/live')->json('awaiting'));
        $this->web($this->user)->get('/superadmin/support-tickets?status=awaiting&q=phpunit')->assertOk()
            ->assertSee('phpunit waiting')->assertDontSee('phpunit answered');
        $this->assertNotEmpty($waiting);
    }

    public function test_the_client_closes_the_ticket_and_writing_opens_it()
    {
        $ticket = $this->ticket();
        $id = $ticket['id'];
        $first = $ticket['messages'][0]['id'];
        $closed = $this->postJson(self::URL."/tickets/$id/close", ['after_id' => $first])->assertOk()->json('data');
        $this->assertSame('closed', $closed['status']);
        $this->assertTrue($closed['messages'][0]['is_note']);
        $saved = SupportTicket::find($id);
        $this->assertFalse($saved->awaiting_support);
        $this->assertFalse((bool) $saved->messages()->where('is_note', 1)->latest('id')->value('is_staff'));
        // Closing again adds nothing
        $this->postJson(self::URL."/tickets/$id/close")->assertOk();
        $this->assertSame(2, $saved->messages()->count());

        $this->postJson(self::URL."/tickets/$id/messages", ['uuid' => (string) Str::uuid(), 'message' => 'Again'])
            ->assertOk()->assertJsonPath('data.status', 'open');

        $other = SupportTicket::create(['ticket_no' => 'TMP-y', 'business_id' => 999999999, 'created_by' => $this->user->id, 'subject' => 'y']);
        $this->postJson(self::URL."/tickets/{$other->id}/close")->assertNotFound();
        $this->web($this->user)->post("/support/$id/close")->assertRedirect();
        $this->assertSame('closed', SupportTicket::find($id)->status);
        $this->web($this->user)->get("/support/$id")->assertOk()->assertDontSee(route('support.close', $id), false);

        $this->web($this->user)->post("/support/{$other->id}/close")->assertNotFound();
        $this->assertSame('open', $other->refresh()->status);
    }

    public function test_the_team_has_buttons_for_resolved_and_closed()
    {
        config(['constants.administrator_usernames' => $this->user->username]);
        $id = $this->ticket()['id'];
        $this->web($this->user)->get("/superadmin/support-tickets/$id")->assertOk()
            ->assertSee('value="resolved"', false)->assertSee('value="closed"', false);
        $this->web($this->user)->post("/superadmin/support-tickets/$id/status", ['status' => 'closed'])->assertRedirect();
        $this->assertSame('closed', SupportTicket::find($id)->status);
    }
}
