<?php

namespace Modules\Connector\Http\Controllers\Api;

use App\Services\SocketService;

/**
 * @group Socket
 * @authenticated
 */
class SocketController extends ApiController
{
    /** Address and token for the live connection; the app asks for a new token when it expires */
    public function token(SocketService $socket)
    {
        if (! $socket->enabled()) {
            return response()->json(['data' => ['enabled' => false]]);
        }

        return response()->json(['data' => [
            'enabled' => true,
            'url' => config('socket.public_url'),
        ] + $socket->token(\Auth::user())]);
    }
}
