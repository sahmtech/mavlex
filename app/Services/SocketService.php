<?php

namespace App\Services;

use App\BusinessLocation;
use App\SupportAgent;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Sends live events to the Socket.IO server. An event only tells the apps that something changed; they read
 * it from the API. A socket server that is down must never fail or delay the operation itself.
 */
class SocketService
{
    private $queue = [];

    private $registered = false;

    public function enabled()
    {
        return ! empty(config('socket.url')) && ! empty(config('socket.secret'));
    }

    public function toLocation($location_id, $event, array $data)
    {
        $this->push('location:'.$location_id, $event, $data);
    }

    public function toUser($user_id, $event, array $data)
    {
        $this->push('user:'.$user_id, $event, $data);
    }

    /** All the connected users of a business */
    public function toBusiness($business_id, $event, array $data)
    {
        $this->push('business:'.$business_id, $event, $data);
    }

    /** The support team */
    public function toSupport($event, array $data)
    {
        $this->push('support', $event, $data);
    }

    /** Signed permission to listen to the user's own events and to those of the branches open to them */
    public function token(User $user)
    {
        $locations = BusinessLocation::where('business_id', $user->business_id)->pluck('id');
        $permitted = $user->permitted_locations($user->business_id);
        if ($permitted !== 'all') {
            $locations = $locations->intersect($permitted);
        }
        $expires_at = time() + config('socket.token_minutes') * 60;
        $body = rtrim(strtr(base64_encode(json_encode([
            'user_id' => (int) $user->id,
            'business_id' => (int) $user->business_id,
            'locations' => $locations->map(function ($id) {
                return (int) $id;
            })->values()->all(),
            'support' => SupportAgent::allows($user),
            'exp' => $expires_at,
        ])), '+/', '-_'), '=');

        return ['token' => $body.'.'.$this->sign('token.'.$body), 'expires_at' => $expires_at];
    }

    public function flush()
    {
        $events = $this->queue;
        $this->queue = [];
        if (empty($events) || ! $this->enabled()) {
            return;
        }

        try {
            $body = json_encode(['events' => $events], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $time = time();
            Http::withHeaders([
                'X-Socket-Timestamp' => $time,
                'X-Socket-Signature' => $this->sign('emit.'.$time.'.'.$body),
            ])->withOptions(['connect_timeout' => 1])->timeout(2)
                ->withBody($body, 'application/json')
                ->post(rtrim(config('socket.url'), '/').'/emit')
                ->throw();
        } catch (\Throwable $e) {
            \Log::warning('Socket events not sent: '.$e->getMessage());
        }
    }

    /** Sent once the change is committed, and after the response was returned to the device */
    private function push($room, $event, array $data)
    {
        if (! $this->enabled()) {
            return;
        }
        DB::afterCommit(function () use ($room, $event, $data) {
            $this->queue[] = compact('room', 'event', 'data');
            if (! $this->registered) {
                $this->registered = true;
                app()->terminating(function () {
                    $this->registered = false;
                    $this->flush();
                });
            }
        });
    }

    private function sign($text)
    {
        return hash_hmac('sha256', $text, config('socket.secret'));
    }
}
