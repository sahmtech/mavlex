<?php

namespace Tests\Feature\Restaurant;

use App\Services\SocketService;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

/** Reads the user and branches of business 131; writes nothing. */
class SocketServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['socket.url' => 'http://socket.test', 'socket.public_url' => 'https://public.test', 'socket.secret' => str_repeat('s', 40)]);
    }

    public function test_events_are_signed_and_sent_together_after_commit()
    {
        Http::fake();
        $socket = app(SocketService::class);
        DB::transaction(function () use ($socket) {
            $socket->toLocation(5, 'order.created', ['order_id' => 1]);
            $socket->toUser(7, 'notification', ['id' => 2]);
            $socket->flush();
            Http::assertNothingSent();
        });
        $socket->flush();

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $time = $request->header('X-Socket-Timestamp')[0];

            return $request->url() === 'http://socket.test/emit'
                && array_column($request['events'], 'room') === ['location:5', 'user:7']
                && $request->header('X-Socket-Signature')[0] === hash_hmac('sha256', "emit.$time.".$request->body(), config('socket.secret'));
        });
    }

    public function test_a_cancelled_change_sends_nothing()
    {
        Http::fake();
        $socket = app(SocketService::class);
        try {
            DB::transaction(function () use ($socket) {
                $socket->toLocation(5, 'order.created', []);
                throw new \RuntimeException('x');
            });
        } catch (\RuntimeException $e) {
        }
        $socket->flush();
        Http::assertNothingSent();
    }

    public function test_a_stopped_server_does_not_fail_the_operation()
    {
        Http::fake(['*' => Http::response('', 500)]);
        $socket = app(SocketService::class);
        $socket->toLocation(5, 'order.created', []);
        $socket->flush();

        config(['socket.url' => null]);
        $socket->toLocation(5, 'order.created', []);
        $socket->flush();
        Http::assertSentCount(1);
    }

    public function test_the_token_holds_the_branches_of_the_user_only()
    {
        $user = User::where('business_id', 131)->find(339);
        if (empty($user)) {
            $this->markTestSkipped('Business 131 not available');
        }
        $this->getJson('/connector/api/socket-token')->assertStatus(401);

        Passport::actingAs($user);
        $data = $this->getJson('/connector/api/socket-token')->assertOk()->assertJsonPath('data.url', 'https://public.test')->json('data');
        [$body, $signature] = explode('.', $data['token']);
        $this->assertSame(hash_hmac('sha256', 'token.'.$body, config('socket.secret')), $signature);
        $claims = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        $this->assertSame(131, $claims['business_id']);
        $this->assertEqualsCanonicalizing(DB::table('business_locations')->where('business_id', 131)->pluck('id')->all(), $claims['locations']);
    }
}
