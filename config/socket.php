<?php

/*
 * Socket.IO server (folder socket-server): live events for the cashier, waiter and kitchen apps.
 * Without a url or a secret nothing is sent, and the apps read the orders from the API.
 */
return [
    // Where Laravel sends the events
    'url' => env('SOCKET_URL'),

    // Where the apps connect
    'public_url' => env('SOCKET_PUBLIC_URL', env('SOCKET_URL')),

    // The same value as in socket-server/.env
    'secret' => env('SOCKET_SECRET'),

    'token_minutes' => 60,
];
